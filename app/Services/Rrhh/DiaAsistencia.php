<?php

namespace App\Services\Rrhh;

use App\Enums\EstadoDia;
use Carbon\CarbonImmutable;

/** Resultado del cálculo de asistencia de un empleado en un día. */
final readonly class DiaAsistencia
{
    /**
     * @param  list<string>  $marcas  fichadas del día (H:i)
     */
    public function __construct(
        public CarbonImmutable $fecha,
        public EstadoDia $estado,
        public array $marcas = [],
        public int $minutosTarde = 0,
        public string $motivo = '',
        public ?string $horario = null,
        // Falta calculada por SiRex (sin fichadas, muy tarde o sin egreso): el empleado la puede justificar.
        // Las que RRHH ya registró en el sistema viejo son el dato oficial y no.
        public bool $justificable = false,
        // Minutos fichados después del fin del horario (días presentes o tarde): horas devueltas de los contratados.
        public int $minutosExtra = 0,
    ) {}

    /** Minutos mínimos entre ingreso y salida: dos pasadas seguidas de la tarjeta al entrar no son una salida. */
    public const MINUTOS_MINIMOS_SALIDA = 30;

    /** Primera fichada del día (H:i), o null si no fichó. */
    public function ingreso(): ?string
    {
        return $this->marcas[0] ?? null;
    }

    /** Última fichada del día (H:i) si es al menos 30 min posterior al ingreso; si no, todavía no salió. */
    public function salida(): ?string
    {
        if (count($this->marcas) < 2) {
            return null;
        }

        $ultima = $this->marcas[count($this->marcas) - 1];
        $minutos = fn (string $hora) => (int) substr($hora, 0, 2) * 60 + (int) substr($hora, 3, 2);

        return $minutos($ultima) - $minutos($this->marcas[0]) >= self::MINUTOS_MINIMOS_SALIDA ? $ultima : null;
    }
}
