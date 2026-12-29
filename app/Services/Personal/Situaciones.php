<?php

namespace App\Services\Personal;

/** Situación laboral (SIT) del SCO. X, J y D no tienen nombre en el sistema viejo: se muestra la letra. */
final class Situaciones
{
    public const NOMBRES = [
        'P' => 'Permanente',
        'T' => 'Transitorio',
        'S' => 'Locación de servicios',
        'O' => 'Locación de obra',
        'A' => 'Adscripto',
        'G' => 'Gabinete',
        'I' => 'Intervención',
        'E' => 'Estable',
        'X' => 'Situación X',
        'J' => 'Situación J',
        'D' => 'Situación D',
    ];

    public static function nombre(?string $letra): string
    {
        return self::NOMBRES[$letra] ?? "Situación $letra";
    }
}
