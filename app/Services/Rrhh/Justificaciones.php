<?php

namespace App\Services\Rrhh;

use App\Enums\EstadoDia;
use App\Models\Mitiv\Empleado;
use App\Models\RrhhJustificacion;
use App\Models\User;
use App\Services\Rrhh\Contracts\Asistencias;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Justificación de faltas (regla del IPV: ingreso sin egreso, sin fichadas o muy tarde es falta y se puede
 * justificar). El empleado la pide desde Mi RRHH sobre una falta que calculó SiRex; RRHH con permiso de editar
 * la aprueba (el día queda presente) o la rechaza (queda la falta). Todo en tablas de SiRex, detrás de
 * SIREX_RRHH_JUSTIFICACIONES: el sistema viejo no se toca.
 */
final class Justificaciones
{
    public function __construct(private Asistencias $asistencias) {}

    public static function habilitado(): bool
    {
        return (bool) config('sirex.rrhh_justificaciones');
    }

    /** Las del empleado en el mes, por fecha Y-m-d. @return Collection<string, RrhhJustificacion> */
    public function mias(Alcance $alcance, CarbonImmutable $mes): Collection
    {
        if (! self::habilitado() || $alcance->empleadoId === null) {
            return collect();
        }

        return self::entre([$alcance->empleadoId], $mes->startOfMonth(), $mes->endOfMonth())
            ->mapWithKeys(fn (RrhhJustificacion $j) => [$j->fecha->toDateString() => $j]);
    }

    public function pedir(Alcance $alcance, string $fecha, string $motivo): RrhhJustificacion
    {
        abort_unless(self::habilitado(), 404);
        $error = fn (string $campo, string $texto) => throw ValidationException::withMessages([$campo => $texto]);

        if ($alcance->empleadoId === null) {
            $error('fecha', 'Tu usuario no tiene legajo: no podés justificar faltas.');
        }
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            $error('motivo', 'Contá por qué faltó la fichada (al menos 5 letras).');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $error('fecha', 'Fecha inválida.');
        }

        // El día se vuelve a calcular acá: no se confía en lo que manda la pantalla.
        $dia = CarbonImmutable::parse($fecha);
        $calculado = collect($this->asistencias->mes($alcance, (int) $alcance->empleadoId, $dia->year, $dia->month))
            ->first(fn (DiaAsistencia $d) => $d->fecha->isSameDay($dia));
        if ($calculado === null || $calculado->estado !== EstadoDia::Falta || ! $calculado->justificable) {
            $error('fecha', 'Ese día no tiene una falta que se pueda justificar.');
        }
        if (RrhhJustificacion::where('empleado_id', $alcance->empleadoId)->whereDate('fecha', $dia->toDateString())->exists()) {
            $error('fecha', 'Ya justificaste ese día.');
        }

        $j = RrhhJustificacion::create([
            'empleado_id' => $alcance->empleadoId,
            'fecha' => $dia->toDateString(),
            'motivo' => mb_substr($motivo, 0, 1000),
            'estado' => RrhhJustificacion::PENDIENTE,
            'user_id' => $alcance->userId,
        ]);
        self::olvidarContador();

        return $j;
    }

    /**
     * Pendientes de resolver (más viejas primero), con el empleado. Solo RRHH con permiso de editar.
     *
     * @return Collection<int, RrhhJustificacion>
     */
    public function pendientes(Alcance $alcance): Collection
    {
        abort_unless(self::habilitado() && $alcance->rrhh && $alcance->editar, 403);

        $lista = RrhhJustificacion::where('estado', RrhhJustificacion::PENDIENTE)->with('user')->orderBy('fecha')->limit(200)->get();
        $empleados = Empleado::whereIn('id', $lista->pluck('empleado_id')->unique()->all() ?: [0])
            ->get(['id', 'legajo', 'apellido', 'nombre'])->keyBy('id');

        return $lista->each(fn (RrhhJustificacion $j) => $j->setRelation('empleado', $empleados[$j->empleado_id] ?? null));
    }

    public function resolver(Alcance $alcance, int $id, bool $aprobar, ?string $respuesta, User $usuario): RrhhJustificacion
    {
        abort_unless(self::habilitado() && $alcance->rrhh && $alcance->editar, 403);
        $respuesta = trim((string) $respuesta);
        if (! $aprobar && mb_strlen($respuesta) < 5) {
            throw ValidationException::withMessages(['respuesta' => 'Escribí por qué se rechaza (al menos 5 letras).']);
        }

        $j = DB::connection('mysql_admin')->transaction(function () use ($alcance, $id, $aprobar, $respuesta, $usuario) {
            $j = RrhhJustificacion::query()->lockForUpdate()->findOrFail($id);
            if ($j->estado !== RrhhJustificacion::PENDIENTE) {
                throw ValidationException::withMessages(['respuesta' => 'Esta justificación ya fue resuelta.']);
            }
            // Trazabilidad: nadie resuelve su propia falta.
            if ($alcance->empleadoId !== null && (int) $j->empleado_id === $alcance->empleadoId) {
                throw ValidationException::withMessages(['respuesta' => 'No podés resolver tu propia justificación.']);
            }

            $j->update([
                'estado' => $aprobar ? RrhhJustificacion::APROBADA : RrhhJustificacion::RECHAZADA,
                'resuelta_por_user_id' => $usuario->id,
                'resuelta_at' => now(),
                'respuesta' => $respuesta !== '' ? mb_substr($respuesta, 0, 1000) : null,
            ]);

            return $j;
        });
        self::olvidarContador();

        return $j;
    }

    /** Para el menú de RRHH: cuántas esperan resolución (0 si no le toca). */
    public static function pendientesCount(User $user): int
    {
        if (! self::habilitado() || ! $user->permiso('rrhh_ver') || ! $user->permiso('rrhh_editar')) {
            return 0;
        }

        return Cache::remember('rrhh.justificaciones.pendientes', now()->addMinute(),
            fn () => RrhhJustificacion::where('estado', RrhhJustificacion::PENDIENTE)->count());
    }

    /**
     * Las de varios empleados en un rango (una consulta), para el cálculo de asistencia.
     *
     * @param  list<int>  $empleados
     * @return Collection<int, RrhhJustificacion>
     */
    public static function entre(array $empleados, CarbonImmutable $desde, CarbonImmutable $hasta): Collection
    {
        return RrhhJustificacion::whereIn('empleado_id', $empleados ?: [0])
            ->whereBetween('fecha', [$desde->startOfDay()->toDateTimeString(), $hasta->endOfDay()->toDateTimeString()])
            ->get();
    }

    /** El día con la decisión: aprobada = presente (con la constancia); pendiente o rechazada sigue siendo falta. */
    public static function aplicar(DiaAsistencia $dia, RrhhJustificacion $j): DiaAsistencia
    {
        return match ($j->estado) {
            RrhhJustificacion::APROBADA => new DiaAsistencia($dia->fecha, EstadoDia::Presente, $dia->marcas, 0,
                'Justificada por RRHH: '.$j->motivo, $dia->horario),
            RrhhJustificacion::RECHAZADA => new DiaAsistencia($dia->fecha, EstadoDia::Falta, $dia->marcas, $dia->minutosTarde,
                $dia->motivo.' · justificación rechazada', $dia->horario),
            default => new DiaAsistencia($dia->fecha, EstadoDia::Falta, $dia->marcas, $dia->minutosTarde,
                $dia->motivo.' · justificación pendiente', $dia->horario, justificable: true),
        };
    }

    private static function olvidarContador(): void
    {
        Cache::forget('rrhh.justificaciones.pendientes');
    }
}
