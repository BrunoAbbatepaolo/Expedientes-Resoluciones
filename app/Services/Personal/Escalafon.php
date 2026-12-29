<?php

namespace App\Services\Personal;

/** Escalafón del SCO (escal05): 2 % del básico por año de antigüedad; con vales alimentarios el básico es el 81 %. */
final class Escalafon
{
    private const POR_ANIO = 0.02;

    private const CON_VALES = 0.81;

    /** @return array{basico: float, adicional: float, total: float} */
    public static function calcular(float $basicoCategoria, bool $conVales, int $anios): array
    {
        $basico = $conVales ? $basicoCategoria * self::CON_VALES : $basicoCategoria;
        $adicional = max(0, $anios) * self::POR_ANIO * $basico;

        return ['basico' => round($basico, 2), 'adicional' => round($adicional, 2), 'total' => round($basico + $adicional, 2)];
    }
}
