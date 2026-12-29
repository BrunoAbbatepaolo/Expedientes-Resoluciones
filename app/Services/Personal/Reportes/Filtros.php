<?php

namespace App\Services\Personal\Reportes;

use App\Models\PersonalOficina;
use App\Services\Personal\Situaciones;
use InvalidArgumentException;

/** Filtros de los reportes: se definen una vez y cada reporte dice cuáles usa. */
final class Filtros
{
    /** clave => [etiqueta, lista | numero | fecha] */
    public const DEFINICIONES = [
        'situacion' => ['Situación laboral', 'lista'],
        'oficina' => ['Oficina', 'lista'],
        'cat_desde' => ['Categoría desde', 'numero'],
        'cat_hasta' => ['Categoría hasta', 'numero'],
        'sexo' => ['Sexo', 'lista'],
        'ingreso_desde' => ['Ingreso desde', 'fecha'],
        'ingreso_hasta' => ['Ingreso hasta', 'fecha'],
        'edad_min' => ['Edad desde', 'numero'],
        'edad_max' => ['Edad hasta', 'numero'],
        'mes_nacimiento' => ['Mes de cumpleaños', 'lista'],
        'antiguedad_anios' => ['Años justos de antigüedad total', 'numero'],
        'ext_horaria' => ['Extensión horaria', 'lista'],
        'referencia' => ['Calcular a la fecha', 'fecha'],
        'tipo' => ['Tipo', 'lista'],
        'anio' => ['Año', 'numero'],
        'mes' => ['Mes', 'lista'],
        'codigo' => ['Código', 'numero'],
        'legajo' => ['Legajo', 'numero'],
    ];

    /** Combinaciones de exthor25a: [etiqueta, extensión, dedicación]. L.D. no mira la dedicación. */
    public const EXTENSIONES = [
        'ld' => ['L.D.', 'L.D.', null],
        '75-25' => ['75 % con dedicación 25', '75', 25],
        '100-25' => ['100 % con dedicación 25', '100', 25],
        '100-100' => ['100 % con dedicación 100', '100', 100],
        '100-125' => ['100 % con dedicación 125', '100', 125],
    ];

    public const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public const TIPOS = ['R' => 'Retenciones', 'A' => 'Asignaciones'];

    /** @return array<int|string, string> */
    public static function opciones(string $filtro): array
    {
        return match ($filtro) {
            'situacion' => Situaciones::NOMBRES,
            'oficina' => self::oficinas(),
            'sexo' => ['F' => 'Femenino', 'M' => 'Masculino'],
            'tipo' => self::TIPOS,
            'mes', 'mes_nacimiento' => self::MESES,
            'ext_horaria' => array_map(fn (array $e) => $e[0], self::EXTENSIONES),
            default => [],
        };
    }

    /** @return array<int, string> código => "72 - COMPUTOS" */
    public static function oficinas(): array
    {
        return PersonalOficina::where('subcodigo', 0)->orderBy('codigo')->pluck('nombre', 'codigo')
            ->map(fn (?string $nombre, int $codigo) => "$codigo - $nombre")->all();
    }

    /**
     * Los filtros de ese reporte que tienen valor. Uno inválido se rechaza: ignorarlo mostraría más de lo pedido.
     *
     * @param  array<string, mixed>  $valores
     * @return array<string, string>
     */
    public static function validar(Reporte $reporte, array $valores): array
    {
        $validos = [];
        foreach ($reporte->filtros as $filtro) {
            $valor = $valores[$filtro] ?? '';
            if ($valor === '' || ! is_scalar($valor)) {
                continue;
            }
            $valor = (string) $valor;
            [$etiqueta, $tipo] = self::DEFINICIONES[$filtro];
            $sirve = match ($tipo) {
                'numero' => ctype_digit($valor) && strlen($valor) <= 9,
                'fecha' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]),
                default => array_key_exists($valor, self::opciones($filtro)),
            };
            if (! $sirve) {
                throw new InvalidArgumentException("El valor de \"$etiqueta\" no es válido.");
            }
            $validos[$filtro] = $valor;
        }
        if ($reporte->fuente === 'novedades' && ! isset($validos['anio']) && ! isset($validos['legajo'])) {
            throw new InvalidArgumentException('Indicá el año o el legajo: son más de 300.000 novedades.');
        }

        return $validos;
    }
}
