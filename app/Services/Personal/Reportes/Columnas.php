<?php

namespace App\Services\Personal\Reportes;

use App\Services\Personal\Antiguedad;
use App\Services\Personal\Escalafon;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Columnas que puede mostrar cada fuente: clave => [etiqueta, cómo sale de la fila]. Un importe se devuelve como
 * float; el resto, como texto o entero. Quien la muestra le da formato.
 */
final class Columnas
{
    /** @return array<string, array{string, \Closure(object, Contexto): (string|int|float|null)}> */
    public static function para(string $fuente): array
    {
        return match ($fuente) {
            'personal' => self::personal(),
            'pasivos' => self::pasivos(),
            'novedades' => self::novedades(),
            'familiares' => self::familiares(),
            'oficinas' => [
                'codigo' => ['Código', fn ($f) => $f->codigo],
                'oficina' => ['Oficina', fn ($f) => $f->nombre],
                'subcodigo' => ['Sub', fn ($f) => $f->subcodigo],
                'suboficina' => ['Subdepartamento', fn ($f) => $f->subnombre],
                'responsable' => ['Responsable', fn ($f) => $f->responsable],
            ],
            'codigos' => [
                'codigo' => ['Código', fn ($f) => $f->codigo],
                'descripcion' => ['Descripción', fn ($f) => $f->descripcion],
                'tipo' => ['Tipo', fn ($f) => self::tipo($f->tipo)],
                'porcentaje' => ['Porcentaje', fn ($f) => self::importe($f->porcentaje)],
                'monto' => ['Monto', fn ($f) => self::importe($f->monto)],
            ],
            'tipos_inasistencia' => [
                'codigo' => ['Código', fn ($f) => $f->codigo],
                'descripcion' => ['Descripción', fn ($f) => $f->descripcion],
            ],
            'categorias' => [
                'categoria' => ['Categoría', fn ($f) => $f->categoria],
                'basico' => ['Básico', fn ($f) => self::importe($f->basico)],
                'hora_50' => ['Hora 50 %', fn ($f) => self::importe($f->hora_50)],
                'hora_100' => ['Hora 100 %', fn ($f) => self::importe($f->hora_100)],
                'minuto_50' => ['Minuto 50 %', fn ($f) => self::importe($f->minuto_50)],
                'minuto_100' => ['Minuto 100 %', fn ($f) => self::importe($f->minuto_100)],
            ],
            default => [],
        };
    }

    /**
     * Para x-personal.tabla: etiquetas y filas con esas columnas.
     *
     * @param  list<string>  $columnas
     * @param  iterable<object>  $filas
     * @return array{columnas: list<string>, filas: list<list<string|int|float|null>>}
     */
    public static function tabla(string $fuente, array $columnas, iterable $filas, Contexto $c): array
    {
        $definidas = self::para($fuente);

        return [
            'columnas' => array_map(fn (string $col) => $definidas[$col][0], $columnas),
            'filas' => collect($filas)->map(fn (object $f) => array_map(fn (string $col) => $definidas[$col][1]($f, $c), $columnas))->values()->all(),
        ];
    }

    /** @return array{int, int, int} desde el ingreso más los servicios públicos y privados reconocidos */
    public static function antiguedadTotal(object $f, Contexto $c): array
    {
        return Antiguedad::sumar(Antiguedad::calcular($f->fecha_ingreso, $c->referencia), self::publicos($f), self::privados($f));
    }

    public static function fecha(DateTimeInterface|string|null $fecha): ?string
    {
        return $fecha === null ? null : Carbon::parse($fecha)->format('d/m/Y');
    }

    /** null y cero se muestran vacíos: en el SCO un importe sin cargar es 0. */
    public static function importe(mixed $valor): ?float
    {
        return (float) $valor === 0.0 ? null : (float) $valor;
    }

    /** Un valor listo para pantalla o papel: los importes, con dos decimales. */
    public static function mostrar(string|int|float|null $valor): string
    {
        return is_float($valor) ? number_format($valor, 2, ',', '.') : (string) $valor;
    }

    public static function tipo(?string $tipo): string
    {
        return ['R' => 'Retención', 'A' => 'Asignación'][$tipo] ?? '';
    }

    private static function personal(): array
    {
        return [
            'situacion' => ['Sit.', fn ($f) => $f->situacion],
            'legajo' => ['Legajo', fn ($f) => $f->legajo],
            'nombre' => ['Apellido y nombre', fn ($f) => $f->nombre],
            'oficina' => ['Oficina', fn ($f, $c) => $c->oficina($f->oficina)],
            'categoria' => ['Cat.', fn ($f) => $f->categoria],
            'interina' => ['Cat. int.', fn ($f) => $f->categoria_interina],
            'complemento' => ['Compl.', fn ($f) => $f->categoria_complemento],
            'permanencia' => ['Perm. cat.', fn ($f) => $f->permanencia_categoria],
            'funcion' => ['Función', fn ($f) => $f->funcion],
            'titulo' => ['Título', fn ($f) => $f->titulo],
            'ingreso' => ['Ingreso', fn ($f) => self::fecha($f->fecha_ingreso)],
            'vencimiento' => ['Vto. contrato', fn ($f) => self::fecha($f->vencimiento)],
            'resolucion' => ['Resolución', fn ($f) => $f->resolucion_ingreso],
            'antiguedad' => ['Antigüedad', fn ($f, $c) => Antiguedad::texto(Antiguedad::calcular($f->fecha_ingreso, $c->referencia))],
            'publicos' => ['Serv. públicos', fn ($f) => Antiguedad::texto(self::publicos($f))],
            'privados' => ['Serv. privados', fn ($f) => Antiguedad::texto(self::privados($f))],
            'antiguedad_total' => ['Antigüedad total', fn ($f, $c) => Antiguedad::texto(self::antiguedadTotal($f, $c))],
            'anios_totales' => ['Años', fn ($f, $c) => self::anios($f, $c)],
            'documento' => ['Documento', fn ($f) => trim("$f->tipo_documento $f->documento")],
            'cuil' => ['CUIL', fn ($f) => $f->cuil],
            'nacimiento' => ['Nacimiento', fn ($f) => self::fecha($f->fecha_nacimiento)],
            'edad' => ['Edad', fn ($f, $c) => Antiguedad::edad($f->fecha_nacimiento, $c->referencia)],
            'sexo' => ['Sexo', fn ($f) => $f->sexo],
            'domicilio' => ['Domicilio', fn ($f) => $f->domicilio],
            'telefono' => ['Teléfono', fn ($f) => $f->telefono],
            'ipss' => ['Nro. IPSS', fn ($f) => $f->afiliado_ipss],
            'vales' => ['Vales', fn ($f) => $f->vales ? 'Sí' : 'No'],
            'bono' => ['Bono mat.', fn ($f) => $f->bono_maternal ? 'Sí' : 'No'],
            'tarjeta' => ['Tarjeta', fn ($f) => $f->tarjeta],
            'ext_horaria' => ['Ext. horaria', fn ($f) => $f->extension_horaria === '0' ? null : $f->extension_horaria],
            'dedicacion' => ['Dedicación func.', fn ($f) => $f->dedicacion_funcional],
            'basico' => ['Básico', fn ($f, $c) => self::escalafon($f, $c, $f->categoria)['basico']],
            'adicional' => ['Adic. antigüedad', fn ($f, $c) => self::escalafon($f, $c, $f->categoria)['adicional']],
            'sueldo' => ['Básico + adicional', fn ($f, $c) => self::escalafon($f, $c, $f->categoria)['total']],
            'dif_interina' => ['Dif. básico int.', fn ($f, $c) => self::interina($f, $c, 'basico')],
            'adicional_interina' => ['Adic. dif. int.', fn ($f, $c) => self::interina($f, $c, 'adicional')],
            'observaciones' => ['Observaciones', fn ($f) => $f->observaciones],
        ];
    }

    private static function pasivos(): array
    {
        // Lo que el SCO no guarda de un pasivo no se ofrece: saldría siempre vacío, o como "No".
        return array_diff_key(self::personal(), array_flip(['permanencia', 'vencimiento', 'privados', 'vales', 'bono', 'dedicacion'])) + [
            'fecha_baja' => ['Fecha de baja', fn ($f) => self::fecha($f->fecha_baja)],
            'resolucion_baja' => ['Res. de baja', fn ($f) => $f->resolucion_baja],
        ];
    }

    private static function novedades(): array
    {
        return [
            'periodo' => ['Período', fn ($f) => sprintf('%02d/%d', $f->mes, $f->anio)],
            'situacion' => ['Sit.', fn ($f) => $f->situacion],
            'legajo' => ['Legajo', fn ($f) => $f->legajo],
            'nombre' => ['Apellido y nombre', fn ($f, $c) => $c->persona($f->situacion, $f->legajo)],
            'codigo' => ['Cód.', fn ($f) => $f->codigo],
            'descripcion' => ['Descripción', fn ($f, $c) => $c->descripcion($f->codigo)],
            'tipo' => ['Tipo', fn ($f, $c) => self::tipo($c->tipo($f->codigo))],
            'cantidad' => ['Días/cant.', fn ($f) => (int) $f->cantidad ?: null],
            'monto' => ['Monto', fn ($f) => self::importe($f->monto)],
            'vencimiento' => ['Vto.', fn ($f) => self::vencimiento($f)],
            'observaciones' => ['Observaciones', fn ($f) => $f->observaciones],
            'cargado' => ['Cargado', fn ($f) => self::fecha($f->modificado_sco)],
            'operador' => ['Operador', fn ($f) => $f->operador],
        ];
    }

    private static function familiares(): array
    {
        return [
            'situacion' => ['Sit.', fn ($f) => $f->situacion],
            'legajo' => ['Legajo', fn ($f) => $f->legajo],
            'empleado' => ['Persona', fn ($f, $c) => $c->persona($f->situacion, $f->legajo)],
            'codigo' => ['Cód.', fn ($f) => $f->codigo],
            'parentesco' => ['Asignación', fn ($f, $c) => $c->descripcion($f->codigo)],
            'nombre' => ['Familiar', fn ($f) => $f->nombre],
            'documento' => ['CUIL/DNI', fn ($f) => $f->documento],
            'nacimiento' => ['Nacimiento', fn ($f) => self::fecha($f->fecha_nacimiento)],
            'edad' => ['Edad', fn ($f, $c) => Antiguedad::edad($f->fecha_nacimiento, $c->referencia)],
            'sexo' => ['Sexo', fn ($f) => $f->sexo],
            'escolaridad' => ['Escolaridad', fn ($f, $c) => $f->escolaridad === null ? null : trim("$f->escolaridad ".$c->descripcion($f->escolaridad))],
            'nivel' => ['Nivel', fn ($f) => $f->nivel],
            'grado' => ['Grado', fn ($f) => $f->grado],
            'ayuda_escolar' => ['Ayuda escolar', fn ($f) => self::importe($f->monto_ayuda)],
            'observaciones' => ['Observaciones', fn ($f) => $f->observaciones],
        ];
    }

    /** Vencimiento de un descuento en cuotas (mes/año). */
    public static function vencimiento(object $novedad): ?string
    {
        return $novedad->vence_anio === null ? null : sprintf('%02d/%d', $novedad->vence_mes, $novedad->vence_anio);
    }

    /** @return array{int, int, int} */
    public static function publicos(object $f): array
    {
        return [(int) $f->publicos_anios, (int) $f->publicos_meses, (int) $f->publicos_dias];
    }

    /** @return array{int, int, int} */
    public static function privados(object $f): array
    {
        return [(int) $f->privados_anios, (int) $f->privados_meses, (int) $f->privados_dias];
    }

    /** Años para el escalafón (escal05): desde el ingreso más los años públicos reconocidos. */
    private static function anios(object $f, Contexto $c): int
    {
        return Antiguedad::calcular($f->fecha_ingreso, $c->referencia)[0] + (int) $f->publicos_anios;
    }

    /** @return array{basico: float, adicional: float, total: float} */
    private static function escalafon(object $f, Contexto $c, ?int $categoria): array
    {
        return Escalafon::calcular($c->basico($categoria), (bool) $f->vales, self::anios($f, $c));
    }

    /** Lo que suma la categoría interina sobre la titular; vacío si no tiene. */
    private static function interina(object $f, Contexto $c, string $importe): ?float
    {
        if (! $f->categoria_interina) {
            return null;
        }

        return round(self::escalafon($f, $c, $f->categoria_interina)[$importe] - self::escalafon($f, $c, $f->categoria)[$importe], 2);
    }
}
