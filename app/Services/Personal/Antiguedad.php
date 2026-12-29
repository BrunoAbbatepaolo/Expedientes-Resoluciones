<?php

namespace App\Services\Personal;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Antigüedad y edad con las reglas del SCO (lisant24, lisant25, escal05): año de 365 días y mes de 30, no el
 * calendario, para que los listados den lo mismo que los viejos. La de RRHH es otra (vacaciones): no se mezclan.
 *
 * Una antigüedad es [años, meses, días].
 */
final class Antiguedad
{
    /** @return array{int, int, int} ceros si falta el ingreso o es posterior a la fecha */
    public static function calcular(?DateTimeInterface $ingreso, DateTimeInterface $hasta): array
    {
        $dias = $ingreso === null ? 0 : max(0, self::enDias($hasta) - self::enDias($ingreso));
        $resto = $dias % 365;

        return [intdiv($dias, 365), intdiv($resto, 30), $resto % 30];
    }

    /**
     * Suma años con años, meses con meses y días con días; después, más de 30 días pasan a un mes (30 justos no) y
     * más de 11 meses a un año.
     *
     * @param  array{int, int, int}  ...$partes
     * @return array{int, int, int}
     */
    public static function sumar(array ...$partes): array
    {
        [$anios, $meses, $dias] = array_map(fn (int $i) => array_sum(array_column($partes, $i)), [0, 1, 2]);

        while ($dias > 30) {
            $dias -= 30;
            $meses++;
        }

        return [$anios + intdiv($meses, 12), $meses % 12, $dias];
    }

    /** Años cumplidos a esa fecha. */
    public static function edad(?DateTimeInterface $nacimiento, DateTimeInterface $hasta): ?int
    {
        return $nacimiento === null ? null : (int) Carbon::instance($nacimiento)->diffInYears($hasta);
    }

    /** @param  array{int, int, int}  $antiguedad */
    public static function texto(array $antiguedad): string
    {
        return vsprintf('%d a %d m %d d', $antiguedad);
    }

    private static function enDias(DateTimeInterface $fecha): int
    {
        return (int) $fecha->format('Y') * 365 + (int) $fecha->format('n') * 30 + (int) $fecha->format('j');
    }
}
