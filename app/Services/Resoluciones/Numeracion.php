<?php

namespace App\Services\Resoluciones;

use App\Models\Oficina;
use App\Models\Resolucion;
use App\Models\User;

/**
 * Número de resolución: nnnnnnn/aaaa o nnnnnnn/aa (hasta 7 dígitos, sin ceros adelante, y el año de la fecha de la
 * resolución, completo o corto), correlativo por año: "2108/26" y "2108/2026" son el mismo número. Lo lleva una sola
 * oficina (oficinas.numera_resoluciones). Las reglas se aplican solo a números nuevos o cambiados: los viejos
 * ("0000600/2026") se siguen pudiendo editar sin tocarlos.
 */
final class Numeracion
{
    public const FORMATO = '#^[1-9]\d{0,6}/(\d{4}|\d{2})$#';

    /** "0000123/2026", "123/2026" o "123/26" → [123, 2026]; null si no es un número de resolución reconocible. */
    public static function partes(?string $numero): ?array
    {
        if (! preg_match('#^\s*0*(\d{1,7})\s*/\s*(\d{4}|\d{2})\s*$#', (string) $numero, $m)) {
            return null;
        }

        $anio = (int) $m[2];

        return [(int) $m[1], $anio < 100 ? 2000 + $anio : $anio];
    }

    /** El siguiente correlativo del año (el mayor de ese año + 1), p. ej. "124/2026". */
    public static function siguiente(?int $anio = null): string
    {
        $anio ??= (int) now()->format('Y');
        $corto = substr((string) $anio, -2);

        $mayor = Resolucion::withTrashed()
            ->where(fn ($q) => $q->where('numero_resolucion', 'like', "%/{$anio}")->orWhere('numero_resolucion', 'like', "%/{$corto}"))
            ->pluck('numero_resolucion')
            ->map(fn ($n) => self::partes($n))
            ->filter(fn ($p) => $p !== null && $p[1] === $anio)
            ->max(fn ($p) => $p[0]) ?? 0;

        return ($mayor + 1).'/'.$anio;
    }

    /**
     * Por qué no se puede usar este número (null = se puede). Formato, año de la fecha de la resolución, oficina que
     * numera y que no esté repetido. $exceptoId: la propia resolución al editarla.
     */
    public static function error(string $numero, User $usuario, ?int $exceptoId = null, ?string $fecha = null): ?string
    {
        $numero = trim($numero);
        $anioFecha = self::anioDe($fecha);
        if (! preg_match(self::FORMATO, $numero)) {
            return 'El número de resolución tiene que ser el número y el año, sin ceros adelante (por ejemplo '.self::siguiente($anioFecha).' o con el año corto).';
        }

        if ($error = self::errorDeAnio($numero, $anioFecha)) {
            return $error;
        }

        if (! self::puedeNumerar($usuario)) {
            return 'Los números de resolución los asigna '.self::nombreNumeradora(Oficina::numeradorasDeResoluciones()[0]).'.';
        }

        [$n, $anio] = self::partes($numero);
        $corto = substr((string) $anio, -2);
        $repetida = Resolucion::query()
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            // También los viejos con año corto: "2108/26" es el mismo número que "2108/2026".
            ->where(fn ($q) => $q->where('numero_resolucion', 'like', "%/{$anio}")->orWhere('numero_resolucion', 'like', "%/{$corto}"))
            ->pluck('numero_resolucion')
            ->contains(fn ($otro) => self::partes($otro) === [$n, $anio]);

        return $repetida ? "Ya hay una resolución con el número {$numero}." : null;
    }

    /** ¿La oficina del usuario numera? Si ninguna está marcada como numeradora, numeran todas (como antes). */
    public static function puedeNumerar(?User $usuario): bool
    {
        $numeradoras = Oficina::numeradorasDeResoluciones();

        return $numeradoras === [] || in_array((int) $usuario?->oficinaIdPara('resolucion_editar'), $numeradoras, true);
    }

    /**
     * Regla de validación para un número nuevo. $original: el que ya tenía (si no cambió, no se valida: los viejos
     * siguen editables; solo si cambió la fecha a otro año, el año del número tiene que acompañarla). $fecha: la de
     * la resolución (Y-m-d), de la que sale el año del número; $fechaOriginal: la que tenía.
     */
    public static function regla(?int $exceptoId = null, ?string $original = null, ?string $fecha = null, ?string $fechaOriginal = null): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $fallar) use ($exceptoId, $original, $fecha, $fechaOriginal) {
            $valor = trim((string) $valor);
            if ($valor === '') {
                return;
            }

            if ($valor === trim((string) $original)) {
                $cambioAnio = $fechaOriginal !== null && self::anioDe($fechaOriginal) !== self::anioDe($fecha);
                $error = $cambioAnio && self::partes($valor) ? self::errorDeAnio($valor, self::anioDe($fecha)) : null;
            } else {
                $usuario = auth()->user();
                $error = $usuario instanceof User ? self::error($valor, $usuario, $exceptoId, $fecha) : 'Sin sesión.';
            }

            if ($error !== null) {
                $fallar($error);
            }
        };
    }

    /** Año de una fecha Y-m-d (null si no hay o no es válida). */
    public static function anioDe(?string $fecha): ?int
    {
        return preg_match('/^(\d{4})-\d{2}-\d{2}/', (string) $fecha, $m) ? (int) $m[1] : null;
    }

    private static function errorDeAnio(string $numero, ?int $anioFecha): ?string
    {
        $partes = self::partes($numero);
        if ($anioFecha === null || $partes === null || $partes[1] === $anioFecha) {
            return null;
        }

        return "El año del número ({$partes[1]}) tiene que ser el de la fecha de la resolución ({$anioFecha}).";
    }

    private static function nombreNumeradora(int $id): string
    {
        return Oficina::query()->whereKey($id)->value('nombre') ?? 'la oficina de despacho';
    }
}
