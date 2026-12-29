<?php

namespace App\Services\Personal\Sco;

use Carbon\CarbonImmutable;

/** Convierte los textos de la exportación del SCO a valores de PHP. Lo imposible no se corrige: queda vacío. */
final class ValorSco
{
    public static function texto(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }

    public static function entero(?string $valor): int
    {
        return (int) trim((string) $valor);
    }

    /** Código de otra tabla: en el SCO, 0 es "sin dato". */
    public static function referencia(?string $valor): ?int
    {
        return self::entero($valor) ?: null;
    }

    /** Código donde el 0 es un valor real (la oficina 0 es Intervención): solo vacío es "sin dato". */
    public static function codigo(?string $valor): ?int
    {
        return self::texto($valor) === null ? null : self::entero($valor);
    }

    /** Dos decimales, como texto (sin pasar por la precisión de float al guardar). */
    public static function decimal(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return is_numeric($valor) ? number_format((float) $valor, 2, '.', '') : null;
    }

    /** Fecha dd/mm/aaaa real entre 1900 y 2100; si no, null. */
    public static function fecha(?string $valor): ?CarbonImmutable
    {
        if (! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim((string) $valor), $p)) {
            return null;
        }
        [, $dia, $mes, $anio] = array_map('intval', $p);

        return $anio >= 1900 && $anio <= 2100 && checkdate($mes, $dia, $anio)
            ? CarbonImmutable::create($anio, $mes, $dia)
            : null;
    }

    /** ¿Trae algo escrito que no es una fecha posible? Vacía o en ceros no cuenta. */
    public static function fechaRota(?string $valor): bool
    {
        return trim((string) $valor, " /0\t") !== '' && self::fecha($valor) === null;
    }

    public static function digitos(?string $valor): ?string
    {
        return self::texto(preg_replace('/\D/', '', (string) $valor));
    }
}
