<?php

namespace App\Services\Resoluciones;

use App\Models\Oficina;
use App\Models\Resolucion;
use App\Models\User;

/**
 * Número de resolución: nnnnnnn/aaaa (hasta 7 dígitos y el año), correlativo por año. Lo lleva una sola oficina
 * (oficinas.numera_resoluciones). Las reglas se aplican solo a números nuevos o cambiados: los viejos ("2108/26")
 * se siguen pudiendo editar sin tocarlos.
 */
final class Numeracion
{
    public const FORMATO = '#^\d{1,7}/\d{4}$#';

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
     * Por qué no se puede usar este número (null = se puede). Formato, oficina que numera y que no esté repetido.
     * $exceptoId: la propia resolución al editarla.
     */
    public static function error(string $numero, User $usuario, ?int $exceptoId = null): ?string
    {
        $numero = trim($numero);
        if (! preg_match(self::FORMATO, $numero)) {
            return 'El número de resolución tiene que tener el formato nnnnnnn/aaaa (por ejemplo '.self::siguiente().').';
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

    /** Regla de validación para un número nuevo; $original: el que ya tenía (si no cambió, no se valida). */
    public static function regla(?int $exceptoId = null, ?string $original = null): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $fallar) use ($exceptoId, $original) {
            $valor = trim((string) $valor);
            if ($valor === '' || $valor === trim((string) $original)) {
                return;
            }

            $usuario = auth()->user();
            $error = $usuario instanceof User ? self::error($valor, $usuario, $exceptoId) : 'Sin sesión.';
            if ($error !== null) {
                $fallar($error);
            }
        };
    }

    private static function nombreNumeradora(int $id): string
    {
        return Oficina::query()->whereKey($id)->value('nombre') ?? 'la oficina de despacho';
    }
}
