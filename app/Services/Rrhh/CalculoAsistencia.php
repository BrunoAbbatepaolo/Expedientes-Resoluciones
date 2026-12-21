<?php

namespace App\Services\Rrhh;

use App\Enums\EstadoDia;
use Carbon\CarbonImmutable;

/**
 * Estado de asistencia de un día, sin acceso a datos (todo entra por parámetro).
 *
 * Reemplaza la lógica del proceso de reloj del sistema viejo para mostrar: evalúa los
 * dos turnos y usa tolerancias configurables. Lo que el viejo ya registró como
 * inasistencia es el dato oficial y manda sobre lo calculado.
 */
class CalculoAsistencia
{
    public function __construct(
        private int $toleranciaDefault,
        private int $tipoAusente,
        private int $tipoTarde,
        private int $limiteFalta = 30,
        private int $margenEgreso = 60,
        private int $esperaEgreso = 30,
    ) {}

    /**
     * @param  object|null  $horario  fila de horarios (desde/hasta/tolerancia de mañana y tarde)
     * @param  list<CarbonImmutable>  $marcas  fichadas del día, en orden
     * @param  object|null  $inasistencia  {tipo_inasistencia_id, nombre}
     * @param  bool  $sinFichar  la "licencia" es un régimen que exime de fichar (contratado, gabinete, etc.)
     */
    public function dia(
        CarbonImmutable $fecha,
        ?object $horario,
        array $marcas,
        bool $feriado,
        ?string $licencia,
        ?object $inasistencia,
        CarbonImmutable $ahora,
        bool $sinFichar = false,
    ): DiaAsistencia {
        $fecha = $fecha->startOfDay();
        $horas = array_map(fn (CarbonImmutable $m) => $m->format('H:i'), $marcas);
        $texto = $this->textoHorario($horario);
        $nuevo = fn (EstadoDia $estado, string $motivo = '', int $tarde = 0) => new DiaAsistencia($fecha, $estado, $horas, $tarde, $motivo, $texto);
        $falta = fn (string $motivo, int $tarde = 0) => new DiaAsistencia($fecha, EstadoDia::Falta, $horas, $tarde, $motivo, $texto, justificable: true);

        if ($fecha->gt($ahora->startOfDay())) {
            return $nuevo(EstadoDia::Futuro);
        }

        if ($inasistencia !== null) {
            return match ((int) $inasistencia->tipo_inasistencia_id) {
                $this->tipoAusente => $nuevo(EstadoDia::Falta, 'Ausente (registrado por RRHH)'),
                $this->tipoTarde => $nuevo(EstadoDia::Tarde, 'Llegada tarde (registrada por RRHH)', $this->minutosTarde($fecha, $horario, $marcas)),
                default => $nuevo(EstadoDia::Justificado, (string) $inasistencia->nombre),
            };
        }

        if ($licencia !== null) {
            return $sinFichar
                ? $nuevo(EstadoDia::Justificado, $licencia.' (no ficha)')
                : $nuevo(EstadoDia::Licencia, $licencia);
        }

        if ($feriado) {
            return $nuevo(EstadoDia::Feriado, 'Feriado o día no laborable');
        }

        [$entrada, $tolerancia] = $this->entrada($fecha, $horario);
        if ($entrada === null) {
            return $nuevo(EstadoDia::Franco, 'Sin horario asignado para este día');
        }

        // Regla del IPV: dentro de la tolerancia es presente; hasta el límite de falta es
        // llegada tarde; después, falta. Se compara por minuto (07:10:45 cuenta como 07:10).
        $limiteFalta = $entrada->addMinutes(max($this->limiteFalta, $tolerancia));
        if ($marcas === []) {
            return $fecha->isSameDay($ahora) && $ahora->lte($limiteFalta)
                ? $nuevo(EstadoDia::Pendiente, 'Todavía puede fichar la entrada')
                : $falta('Sin fichadas (no registrado aún por RRHH)');
        }

        $primera = $marcas[0]->startOfMinute();
        $minutos = $primera->gt($entrada->addMinutes($tolerancia)) ? (int) $entrada->diffInMinutes($primera) : 0;
        if ($minutos > 0 && $primera->gt($limiteFalta)) {
            return $falta("Entró {$minutos} min tarde (más de ".max($this->limiteFalta, $tolerancia).'): cuenta como falta', $minutos);
        }

        if ($this->faltaTurnoTarde($fecha, $horario, $marcas, $ahora)) {
            return $nuevo(EstadoDia::Incompleto, 'Sin fichada del turno tarde');
        }

        // Regla del IPV: ingreso sin egreso es falta (justificable). Tiene que haber una fichada cerca del fin del horario.
        if ($fin = $this->sinEgreso($fecha, $horario, $marcas, $ahora)) {
            return $falta("Entró a las {$primera->format('H:i')} y no fichó la salida (horario hasta las {$fin->format('H:i')})", $minutos);
        }

        // Tiempo que se quedó después del fin del horario (horas devueltas de los contratados).
        $fin = $this->finHorario($fecha, $horario);
        $ultima = end($marcas)->startOfMinute();
        $extra = $fin !== null && $ultima->gt($fin) ? (int) $fin->diffInMinutes($ultima) : 0;

        return $minutos > 0
            ? new DiaAsistencia($fecha, EstadoDia::Tarde, $horas, $minutos, "Entró {$minutos} min después de las {$entrada->format('H:i')}", $texto, minutosExtra: $extra)
            : new DiaAsistencia($fecha, EstadoDia::Presente, $horas, 0, '', $texto, minutosExtra: $extra);
    }

    /** Fin del horario del día: el del turno tarde si tiene, si no el de la mañana. */
    private function finHorario(CarbonImmutable $fecha, ?object $horario): ?CarbonImmutable
    {
        $hasta = ! empty($horario->desde_tarde) && ! empty($horario->hasta_tarde) ? $horario->hasta_tarde : ($horario->hasta_maniana ?? null);

        return empty($hasta) ? null : $fecha->setTimeFromTimeString($hasta);
    }

    public static function tardanzasPorFalta(?int $porFalta = null): int
    {
        return max(1, $porFalta ?? (int) config('sirex.rrhh_tardanzas_por_falta'));
    }

    /** Regla del IPV: cada N llegadas tarde en el mes (config sirex.rrhh_tardanzas_por_falta, 3) equivalen a una falta. */
    public static function faltasPorTardanzas(int $tardanzas, ?int $porFalta = null): int
    {
        return intdiv(max(0, $tardanzas), self::tardanzasPorFalta($porFalta));
    }

    /** @return array{enCiclo: int, limite: int, faltas: int} */
    public static function progresoTardanzas(int $tardanzas, ?int $porFalta = null): array
    {
        $tardanzas = max(0, $tardanzas);
        $limite = self::tardanzasPorFalta($porFalta);

        return [
            'enCiclo' => $tardanzas % $limite,
            'limite' => $limite,
            'faltas' => self::faltasPorTardanzas($tardanzas, $limite),
        ];
    }

    /** @return array{0: CarbonImmutable|null, 1: int} */
    private function entrada(CarbonImmutable $fecha, ?object $horario): array
    {
        if ($horario === null) {
            return [null, 0];
        }

        [$hora, $tol] = ! empty($horario->desde_maniana)
            ? [$horario->desde_maniana, (int) ($horario->tolerancia_maniana ?? 0)]
            : [$horario->desde_tarde ?? null, (int) ($horario->tolerancia_tarde ?? 0)];

        if (empty($hora)) {
            return [null, 0];
        }

        return [$fecha->setTimeFromTimeString($hora), $tol > 0 ? $tol : $this->toleranciaDefault];
    }

    /** @param  list<CarbonImmutable>  $marcas */
    private function minutosTarde(CarbonImmutable $fecha, ?object $horario, array $marcas): int
    {
        [$entrada] = $this->entrada($fecha, $horario);

        return $entrada !== null && $marcas !== [] && $marcas[0]->gt($entrada)
            ? (int) $entrada->diffInMinutes($marcas[0])
            : 0;
    }

    /**
     * Turno partido (sale a la mañana y vuelve a la tarde): tiene que haber alguna fichada
     * desde el fin del turno mañana, una vez vencida la entrada de la tarde.
     *
     * @param  list<CarbonImmutable>  $marcas
     */
    private function faltaTurnoTarde(CarbonImmutable $fecha, ?object $horario, array $marcas, CarbonImmutable $ahora): bool
    {
        if (empty($horario->desde_maniana) || empty($horario->hasta_maniana) || empty($horario->desde_tarde)
            || $horario->hasta_maniana >= $horario->desde_tarde) {
            return false;
        }

        $finManiana = $fecha->setTimeFromTimeString($horario->hasta_maniana);
        $tol = (int) ($horario->tolerancia_tarde ?? 0) ?: $this->toleranciaDefault;
        if ($ahora->lte($fecha->setTimeFromTimeString($horario->desde_tarde)->addMinutes($tol))) {
            return false;
        }

        foreach ($marcas as $m) {
            if ($m->gt($finManiana->addMinutes(30))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fin del horario si ya pasó (con la espera configurada) y no hay ninguna fichada desde $margenEgreso minutos antes
     * de ese fin; null si fichó la salida, todavía puede hacerlo o el horario no tiene fin.
     *
     * @param  list<CarbonImmutable>  $marcas
     */
    private function sinEgreso(CarbonImmutable $fecha, ?object $horario, array $marcas, CarbonImmutable $ahora): ?CarbonImmutable
    {
        $fin = $this->finHorario($fecha, $horario);
        if ($fin === null) {
            return null;
        }

        if ($fin->lte($marcas[0]) || $ahora->lte($fin->addMinutes($this->esperaEgreso))) {
            return null;
        }

        $desde = $fin->subMinutes($this->margenEgreso);
        foreach ($marcas as $m) {
            if ($m->gte($desde)) {
                return null;
            }
        }

        return $fin;
    }

    private function textoHorario(?object $horario): ?string
    {
        if ($horario === null) {
            return null;
        }

        $tramos = [];
        foreach ([['desde_maniana', 'hasta_maniana'], ['desde_tarde', 'hasta_tarde']] as [$d, $h]) {
            if (! empty($horario->{$d})) {
                $tramos[] = substr($horario->{$d}, 0, 5).'–'.substr((string) ($horario->{$h} ?? ''), 0, 5);
            }
        }

        if ($tramos === []) {
            return null;
        }

        return implode(' y ', $tramos).(! empty($horario->especial) ? ' (horario especial)' : '');
    }
}
