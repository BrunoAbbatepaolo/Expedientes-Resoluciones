<?php

namespace App\Services\Resoluciones;

use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Resolucion;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Número de resolución: nnnnnnn/aaaa o nnnnnnn/aa (hasta 7 dígitos, sin ceros adelante, y el año de la fecha de la
 * resolución, completo o corto), correlativo por año: "2108/26" y "2108/2026" son el mismo número. Lo llevan las
 * oficinas marcadas (oficinas.numera_resoluciones: Despacho y, si hace falta, otra más). Las reglas se aplican solo a números nuevos o cambiados: los viejos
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
            $numeradoras = Oficina::numeradorasDeResoluciones();
            $oficinaHabilitada = $numeradoras === [] || in_array((int) $usuario->oficinaIdPara('resolucion_editar'), $numeradoras, true);

            return $oficinaHabilitada
                ? 'No tenés permiso para asignar números de resolución.'
                : 'Los números de resolución los asigna '.self::nombresNumeradoras().'.';
        }

        return self::repetida($numero, $exceptoId) ? "Ya hay una resolución con el número {$numero}." : null;
    }

    /** ¿Otra resolución ya tiene este número? También los viejos con año corto: "2108/26" es el mismo que "2108/2026". */
    public static function repetida(string $numero, ?int $exceptoId = null): bool
    {
        $partes = self::partes($numero);
        if ($partes === null) {
            return false;
        }

        [$n, $anio] = $partes;
        $corto = substr((string) $anio, -2);

        return Resolucion::query()
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
            ->where(fn ($q) => $q->where('numero_resolucion', 'like', "%/{$anio}")->orWhere('numero_resolucion', 'like', "%/{$corto}"))
            ->pluck('numero_resolucion')
            ->contains(fn ($otro) => self::partes($otro) === [$n, $anio]);
    }

    /**
     * Guarda con el número reservado: la validación del formulario corre antes y dos personas podrían pasarla con
     * el mismo número a la vez. Acá se vuelve a mirar dentro de un bloqueo que dura hasta que $guardar termina
     * (y su transacción confirma). Sin número, o con el mismo que ya tenía, guarda directo.
     *
     * @template T
     *
     * @param  \Closure(): T  $guardar
     * @return T
     */
    public static function reservar(?string $numero, ?int $exceptoId, ?string $original, \Closure $guardar): mixed
    {
        $numero = trim((string) $numero);
        if ($numero === '' || $numero === trim((string) $original)) {
            return $guardar();
        }

        return Cache::lock('resoluciones:numeracion', 30)->block(10, function () use ($numero, $exceptoId, $guardar) {
            if (self::repetida($numero, $exceptoId)) {
                throw new \DomainException("Ya hay una resolución con el número {$numero}: alguien lo usó recién. Elegí otro.");
            }

            return $guardar();
        });
    }

    /** Si algún usuario tiene el permiso resolucion_numerar, solo quienes lo tienen numeran. */
    public static function hayNumeradoresDesignados(): bool
    {
        return Permiso::query()->where('nombre', 'resolucion_numerar')->exists();
    }

    /** ¿El usuario puede numerar? Requiere estar en una oficina numeradora (si hay marcadas) y, si hay numeradores designados, tener resolucion_numerar. */
    public static function puedeNumerar(?User $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        $numeradoras = Oficina::numeradorasDeResoluciones();
        if ($numeradoras !== [] && ! in_array((int) $usuario->oficinaIdPara('resolucion_editar'), $numeradoras, true)) {
            return false;
        }

        return ! self::hayNumeradoresDesignados() || $usuario->permiso('resolucion_numerar');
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

    /** "DESPACHO" o "DESPACHO o SECRETARÍA GENERAL": las oficinas que numeran. */
    public static function nombresNumeradoras(): string
    {
        $nombres = Oficina::query()->whereKey(Oficina::numeradorasDeResoluciones())->orderBy('nombre')->pluck('nombre')->all();

        return match (count($nombres)) {
            0 => 'la oficina de despacho',
            1 => $nombres[0],
            default => implode(', ', array_slice($nombres, 0, -1)).' o '.end($nombres),
        };
    }
}
