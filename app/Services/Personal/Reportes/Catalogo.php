<?php

namespace App\Services\Personal\Reportes;

/**
 * Los 16 reportes que reemplazan a los ~75 listados del SCO: eran variantes con otra columna, filtro u orden, que
 * acá se eligen. Qué programa reemplaza cada uno: docs/personal-analisis.md §5 del proyecto Anita.
 */
final class Catalogo
{
    /** @return array<string, Reporte> */
    public static function todos(): array
    {
        $orden = ['nombre' => 'Apellido y nombre', 'legajo' => 'Legajo', 'oficina' => 'Oficina', 'categoria' => 'Categoría', 'ingreso' => 'Fecha de ingreso'];
        $grupo = ['oficina' => 'Oficina', 'situacion' => 'Situación', 'categoria' => 'Categoría'];

        return array_column([
            new Reporte('personal-general', 'Personal', 'Listado de personal',
                'Todo el personal activo, por situación, oficina, categoría o sexo.', 'personal',
                ['situacion', 'oficina', 'cat_desde', 'cat_hasta', 'sexo', 'ingreso_desde', 'ingreso_hasta'],
                ['situacion', 'legajo', 'nombre', 'oficina', 'categoria', 'funcion', 'titulo', 'ingreso'], $orden, $grupo),
            new Reporte('personal-contacto', 'Personal', 'Domicilios y teléfonos',
                'Documento, CUIL, domicilio y teléfono.', 'personal',
                ['situacion', 'oficina'],
                ['legajo', 'nombre', 'documento', 'cuil', 'domicilio', 'telefono'], $orden, ['oficina' => 'Oficina', 'situacion' => 'Situación']),
            new Reporte('personal-categorias', 'Personal', 'Personal por categoría',
                'Titular, interina, complemento y permanencia, con función y título.', 'personal',
                ['situacion', 'oficina', 'cat_desde', 'cat_hasta'],
                ['legajo', 'nombre', 'categoria', 'interina', 'complemento', 'permanencia', 'funcion', 'titulo', 'oficina'],
                ['categoria' => 'Categoría', 'nombre' => 'Apellido y nombre', 'legajo' => 'Legajo'], ['categoria' => 'Categoría', 'oficina' => 'Oficina']),
            new Reporte('personal-cumpleanos', 'Personal', 'Cumpleaños',
                'Quién cumple años en el mes elegido.', 'personal',
                ['mes_nacimiento', 'situacion', 'oficina', 'referencia'],
                ['nombre', 'nacimiento', 'edad', 'oficina'], ['cumple' => 'Día del cumpleaños', 'nombre' => 'Apellido y nombre']),
            new Reporte('personal-ingreso', 'Personal', 'Personal por fecha de ingreso',
                'Quiénes ingresaron en un período.', 'personal',
                ['ingreso_desde', 'ingreso_hasta', 'situacion', 'oficina'],
                ['situacion', 'legajo', 'nombre', 'ingreso', 'oficina', 'funcion'], ['ingreso' => 'Fecha de ingreso', 'nombre' => 'Apellido y nombre']),
            new Reporte('personal-sin-vales', 'Personal', 'Personal sin vales alimentarios',
                'Quiénes no cobran vales; se puede limitar por edad.', 'personal',
                ['situacion', 'oficina', 'edad_min', 'edad_max', 'referencia'],
                ['situacion', 'legajo', 'nombre', 'nacimiento', 'edad', 'oficina', 'vales'], $orden, fijos: ['vales' => 'N']),
            new Reporte('personal-sin-bono', 'Personal', 'Personal sin bono maternal',
                'Quiénes no cobran el bono; se puede limitar por edad o sexo.', 'personal',
                ['situacion', 'sexo', 'edad_min', 'edad_max', 'referencia'],
                ['situacion', 'legajo', 'nombre', 'sexo', 'nacimiento', 'edad', 'bono'], $orden, fijos: ['bono' => 'N']),
            new Reporte('personal-tarjetas', 'Personal', 'Tarjetas y extensión horaria',
                'Número de tarjeta, extensión horaria y dedicación funcional.', 'personal',
                ['situacion', 'oficina', 'ext_horaria'],
                ['situacion', 'legajo', 'nombre', 'oficina', 'tarjeta', 'ext_horaria', 'dedicacion'], $orden, ['oficina' => 'Oficina']),
            new Reporte('personal-antiguedad', 'Antigüedad y escalafón', 'Antigüedad del personal',
                'Desde el ingreso, servicios reconocidos públicos y privados, y el total, a una fecha.', 'personal',
                ['situacion', 'oficina', 'referencia', 'antiguedad_anios'],
                ['situacion', 'legajo', 'nombre', 'ingreso', 'antiguedad', 'publicos', 'privados', 'antiguedad_total', 'oficina'],
                ['antiguedad' => 'Antigüedad total (mayor primero)', 'nombre' => 'Apellido y nombre', 'legajo' => 'Legajo', 'ingreso' => 'Fecha de ingreso'],
                ['situacion' => 'Situación', 'oficina' => 'Oficina']),
            new Reporte('personal-escalafon', 'Antigüedad y escalafón', 'Escalafón',
                'Básico más 2 % por año de servicio; con categoría interina, la diferencia de básico y su adicional.', 'personal',
                ['situacion', 'oficina', 'referencia'],
                ['legajo', 'nombre', 'categoria', 'anios_totales', 'basico', 'adicional', 'sueldo', 'interina', 'dif_interina', 'adicional_interina'],
                $orden, ['situacion' => 'Situación', 'categoria' => 'Categoría']),
            new Reporte('novedades', 'Novedades de haberes', 'Retenciones y asignaciones',
                'Lo cargado en un mes, por persona o por código. Sin mes, todo el año; con un legajo, su historial.', 'novedades',
                ['tipo', 'anio', 'mes', 'situacion', 'codigo', 'legajo'],
                ['situacion', 'legajo', 'nombre', 'codigo', 'descripcion', 'cantidad', 'monto', 'vencimiento', 'observaciones'],
                ['legajo' => 'Legajo', 'nombre' => 'Apellido y nombre', 'codigo' => 'Código', 'monto' => 'Monto (mayor primero)'],
                ['codigo' => 'Código', 'empleado' => 'Persona', 'tipo' => 'Retención / asignación', 'periodo' => 'Mes']),
            new Reporte('familiares', 'Familia', 'Asignaciones familiares',
                'Familiares a cargo, con edad y escolaridad.', 'familiares',
                ['situacion', 'legajo', 'codigo', 'referencia'],
                ['legajo', 'empleado', 'parentesco', 'nombre', 'documento', 'nacimiento', 'edad', 'escolaridad'],
                ['legajo' => 'Legajo', 'nombre' => 'Familiar', 'edad' => 'Edad (mayor primero)'], ['empleado' => 'Persona', 'parentesco' => 'Tipo de asignación']),
            new Reporte('pasivos', 'Pasivos', 'Personal pasivo',
                'Dados de baja, con fecha y resolución.', 'pasivos',
                ['situacion', 'oficina'],
                ['situacion', 'legajo', 'nombre', 'ingreso', 'fecha_baja', 'resolucion_baja'],
                ['legajo' => 'Legajo', 'nombre' => 'Apellido y nombre', 'baja' => 'Fecha de baja'], ['situacion' => 'Situación']),
            new Reporte('tabla-oficinas', 'Tablas', 'Oficinas', 'Departamentos y subdepartamentos.', 'oficinas',
                [], ['codigo', 'oficina', 'subcodigo', 'suboficina'], ['codigo' => 'Código']),
            new Reporte('tabla-codigos', 'Tablas', 'Códigos de retenciones y asignaciones', 'Los que se usan en las novedades.', 'codigos',
                ['tipo'], ['codigo', 'descripcion', 'tipo'], ['codigo' => 'Código', 'nombre' => 'Descripción']),
            new Reporte('tabla-inasistencias', 'Tablas', 'Códigos de inasistencia', 'Tipos de inasistencia del SCO.', 'tipos_inasistencia',
                [], ['codigo', 'descripcion'], ['codigo' => 'Código']),
        ], null, 'clave');
    }

    public static function buscar(string $clave): ?Reporte
    {
        return self::todos()[$clave] ?? null;
    }
}
