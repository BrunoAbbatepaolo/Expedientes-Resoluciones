<?php

namespace App\Services\Rrhh;

use App\Enums\EstadoDia;
use App\Models\RrhhCompensacionHoras;
use App\Models\RrhhJustificacion;
use App\Models\User;
use App\Services\Rrhh\Contracts\Asistencias;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Horas devueltas (regla del IPV): un contratado puede quedarse después de su horario para devolver horas. Lo que
 * fichó después del fin del horario (desde 1 h y hasta 2 h por día) se suma en el mes; con 5 h juntadas (config) RRHH puede compensar una falta de
 * ese mismo mes, que queda justificada. Solo faltas calculadas por SiRex: las que RRHH registró en el sistema viejo
 * se corrigen allá (tipo COMPENSATORIO). Tablas de SiRex, detrás de SIREX_RRHH_JUSTIFICACIONES.
 */
final class HorasDevueltas
{
    public function __construct(private Asistencias $asistencias) {}

    public static function minutosPorFalta(): int
    {
        return max(1, (int) config('sirex.rrhh_devolucion_minutos_por_falta'));
    }

    public static function puedeCompensar(Alcance $alcance): bool
    {
        return Justificaciones::habilitado() && $alcance->rrhh && $alcance->editar;
    }

    /**
     * Resumen del mes a partir de los días ya calculados: minutos devueltos, usados y disponibles.
     *
     * @param  list<DiaAsistencia>  $dias
     * @return array{devueltos: int, usados: int, disponibles: int, por_falta: int}
     */
    public function resumen(int $empleadoId, CarbonImmutable $mes, array $dias): array
    {
        // Por día: desde 1 h después del horario, como mucho 2 h (config) y en horas enteras (1 h 50 min cuenta 1 h).
        $minimo = (int) config('sirex.rrhh_devolucion_minimo_dia');
        $maximo = max($minimo, (int) config('sirex.rrhh_devolucion_maximo_dia'));
        $devueltos = collect($dias)
            ->filter(fn (DiaAsistencia $d) => in_array($d->estado, [EstadoDia::Presente, EstadoDia::Tarde], true) && $d->minutosExtra >= $minimo)
            ->sum(fn (DiaAsistencia $d) => intdiv(min($d->minutosExtra, $maximo), 60) * 60);
        $usados = (int) self::entre([$empleadoId], $mes->startOfMonth(), $mes->endOfMonth())->sum('minutos');

        return [
            'devueltos' => (int) $devueltos,
            'usados' => $usados,
            'disponibles' => max(0, (int) $devueltos - $usados),
            'por_falta' => self::minutosPorFalta(),
        ];
    }

    public function compensar(Alcance $alcance, int $empleadoId, string $fecha, User $usuario): RrhhCompensacionHoras
    {
        abort_unless(self::puedeCompensar($alcance), 403);
        $error = fn (string $texto) => throw ValidationException::withMessages(['compensar' => $texto]);

        if (! VacacionesContratados::esContratado($empleadoId)) {
            $error('Solo los contratados pueden devolver horas.');
        }
        if ($alcance->empleadoId === $empleadoId) {
            $error('No podés compensar tus propias faltas.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $error('Fecha inválida.');
        }

        // Se recalcula el mes acá: no se confía en lo que manda la pantalla.
        $dia = CarbonImmutable::parse($fecha);
        $dias = $this->asistencias->mes($alcance, $empleadoId, $dia->year, $dia->month);
        $calculado = collect($dias)->first(fn (DiaAsistencia $d) => $d->fecha->isSameDay($dia));
        if ($calculado === null || $calculado->estado !== EstadoDia::Falta || ! $calculado->justificable) {
            $error('Ese día no tiene una falta que se pueda compensar.');
        }
        if (RrhhJustificacion::where('empleado_id', $empleadoId)->whereDate('fecha', $dia->toDateString())->exists()) {
            $error('Esa falta ya tiene una justificación: resolvela primero.');
        }

        $porFalta = self::minutosPorFalta();
        if ($this->resumen($empleadoId, $dia, $dias)['disponibles'] < $porFalta) {
            $error('No le alcanzan las horas devueltas del mes: hacen falta '.self::texto($porFalta).'.');
        }

        return RrhhCompensacionHoras::create([
            'empleado_id' => $empleadoId,
            'fecha' => $dia->toDateString(),
            'minutos' => $porFalta,
            'user_id' => $usuario->id,
        ]);
    }

    public function quitar(Alcance $alcance, int $empleadoId, int $id): void
    {
        abort_unless(self::puedeCompensar($alcance), 403);

        RrhhCompensacionHoras::where('empleado_id', $empleadoId)->findOrFail($id)->delete();
    }

    /**
     * Las de varios empleados en un rango (una consulta), para el cálculo de asistencia.
     *
     * @param  list<int>  $empleados
     * @return Collection<int, RrhhCompensacionHoras>
     */
    public static function entre(array $empleados, CarbonImmutable $desde, CarbonImmutable $hasta): Collection
    {
        return RrhhCompensacionHoras::whereIn('empleado_id', $empleados ?: [0])
            ->whereBetween('fecha', [$desde->startOfDay()->toDateTimeString(), $hasta->endOfDay()->toDateTimeString()])
            ->get();
    }

    /** La falta compensada queda justificada, con la constancia. */
    public static function aplicar(DiaAsistencia $dia, RrhhCompensacionHoras $c): DiaAsistencia
    {
        return new DiaAsistencia($dia->fecha, EstadoDia::Justificado, $dia->marcas, 0,
            'Compensada con '.self::texto($c->minutos).' devueltas', $dia->horario);
    }

    /** 300 → "5 h"; 320 → "5 h 20 min"; 45 → "45 min". */
    public static function texto(int $minutos): string
    {
        $h = intdiv($minutos, 60);
        $m = $minutos % 60;

        return trim(($h ? "{$h} h" : '').($m ? " {$m} min" : '')) ?: '0 min';
    }
}
