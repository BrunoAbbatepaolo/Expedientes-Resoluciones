<?php

namespace App\Services\Personal;

use App\Models\PersonalEmpleado;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Contexto;

/** Qué datos muestra cada pestaña de la ficha: etiqueta => valor. */
final class CamposFicha
{
    /** El SCO no los guarda de un pasivo: no se muestran vacíos. */
    private const SOLO_ACTIVOS = [
        'Código postal', 'Correo u observaciones de servicio', 'Observaciones de la función', 'Extensión horaria anterior',
        'Dedicación funcional (%)', 'Porcentaje por título', 'Inicio de transitoriedad', 'Inicio de permanencia', 'Vencimiento del contrato',
        'Permanencia en la categoría', 'Permanencia desde', 'Permanencia hasta', 'Matrícula', 'Servicios privados', 'Observaciones (públicos)',
        'Observaciones (privados)', 'Vales alimentarios', 'Bono maternal', 'Licencias adeudadas (2007 a 2017)', 'Obra social', 'Póliza de seguro', 'Aseguradora',
    ];

    /** @return array<string, string> pestañas con datos del legajo */
    public static function pestanias(PersonalEmpleado $e): array
    {
        return ['datos' => 'Datos personales', 'cargo' => 'Cargo y oficina', 'servicios' => 'Servicios reconocidos', 'complementarios' => 'Complementarios']
            + ($e->estado === 'pasivo' ? ['baja' => 'Baja y haberes'] : []);
    }

    /** @return array<string, string> */
    public static function de(PersonalEmpleado $e, string $pestania, Contexto $c): array
    {
        $activo = $e->estado === 'activo';
        $campos = match ($pestania) {
            'datos' => [
                'Situación laboral' => Situaciones::nombre($e->situacion),
                'Legajo' => $e->legajo,
                'Fecha de nacimiento' => self::nacimiento($e, $c),
                'Sexo' => ['M' => 'Masculino', 'F' => 'Femenino'][$e->sexo] ?? $e->sexo,
                'Estado civil' => $e->estado_civil,
                'Documento' => trim("$e->tipo_documento $e->documento"),
                'CUIL' => $e->cuil,
                'Número de IPSS' => $e->afiliado_ipss,
                'Domicilio' => $e->domicilio,
                'Código postal' => $e->codigo_postal,
                'Teléfono' => $e->telefono,
                'Correo u observaciones de servicio' => $e->contacto,
            ],
            'cargo' => [
                'Oficina' => $e->oficina === null ? null : "$e->oficina - ".$c->oficina($e->oficina),
                'Función' => $e->funcion,
                'Observaciones de la función' => $e->funcion_observaciones,
                'Categoría titular' => $e->categoria,
                'Categoría interina' => $e->categoria_interina,
                'Complemento de categoría' => $e->categoria_complemento,
                'Permanencia en la categoría' => $e->permanencia_categoria,
                'Permanencia desde' => Columnas::fecha($e->permanencia_desde),
                'Permanencia hasta' => Columnas::fecha($e->permanencia_hasta),
                'Fecha de ingreso' => Columnas::fecha($e->fecha_ingreso),
                'Resolución o decreto' => $e->resolucion_ingreso,
                'Inicio de transitoriedad' => Columnas::fecha($e->inicio_transitoriedad),
                'Inicio de permanencia' => Columnas::fecha($e->inicio_permanencia),
                'Vencimiento del contrato' => Columnas::fecha($e->vencimiento),
                'Extensión horaria' => $e->extension_horaria === '0' ? null : $e->extension_horaria,
                'Extensión horaria anterior' => $e->extension_anterior,
                'Dedicación funcional (%)' => $e->dedicacion_funcional,
                'Título' => $e->titulo,
                'Porcentaje por título' => Columnas::importe($e->titulo_porcentaje),
                'Matrícula' => $e->matricula,
                'Observaciones' => $e->observaciones,
            ],
            'servicios' => ($activo ? [
                'Desde el ingreso' => Antiguedad::texto(Antiguedad::calcular($e->fecha_ingreso, $c->referencia)),
            ] : []) + [
                'Servicios públicos' => Antiguedad::texto(Columnas::publicos($e)),
                'Observaciones (públicos)' => $e->publicos_observaciones,
                'Servicios privados' => Antiguedad::texto(Columnas::privados($e)),
                'Observaciones (privados)' => $e->privados_observaciones,
            ] + ($activo ? ['Antigüedad total al '.$c->referencia->format('d/m/Y') => Antiguedad::texto(Columnas::antiguedadTotal($e, $c))] : []),
            'complementarios' => [
                'Vales alimentarios' => $e->vales ? 'Sí' : 'No',
                'Bono maternal' => $e->bono_maternal ? 'Sí' : 'No',
                'Tarjeta magnética' => $e->tarjeta,
                'Obra social' => $e->obra_social,
                'Póliza de seguro' => $e->poliza,
                'Aseguradora' => $e->aseguradora,
                'Licencias adeudadas (2007 a 2017)' => collect($e->licencias_adeudadas)->map(fn ($dias, $anio) => "$anio: $dias días")->implode(' · '),
            ],
            'baja' => [
                'Fecha de baja' => Columnas::fecha($e->fecha_baja),
                'Resolución de baja' => $e->resolucion_baja,
                'Haber bruto' => Columnas::importe($e->haber_bruto),
                'Adicional' => Columnas::importe($e->adicional),
                'Haber líquido' => Columnas::importe($e->haber_liquido),
                'Días de licencia' => $e->dias_licencia,
                'Aporte' => $e->aporte,
            ],
            default => [],
        };

        return array_map(Columnas::mostrar(...), $activo ? $campos : array_diff_key($campos, array_flip(self::SOLO_ACTIVOS)));
    }

    private static function nacimiento(PersonalEmpleado $e, Contexto $c): ?string
    {
        return $e->fecha_nacimiento === null ? null
            : $e->fecha_nacimiento->format('d/m/Y').' ('.Antiguedad::edad($e->fecha_nacimiento, $c->referencia).' años)';
    }
}
