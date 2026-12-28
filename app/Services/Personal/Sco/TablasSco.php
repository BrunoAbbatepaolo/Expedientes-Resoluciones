<?php

namespace App\Services\Personal\Sco;

/**
 * Equivalencia entre las tablas de /u/personal y las de SiRex. El SCO reutilizó campos con otro nombre (LIC01 es el
 * código postal): el significado de cada uno está en docs/personal-integracion.md §3 del proyecto Anita.
 */
final class TablasSco
{
    private const EMPLEADO_COMUN = [
        'nombre' => ['APYNOM', 'texto'],
        'fecha_nacimiento' => ['FECNAC', 'fecha'],
        'sexo' => ['SEX', 'texto'],
        'estado_civil' => ['ESTCIV', 'texto'],
        'tipo_documento' => ['TIPDOC', 'texto'],
        'documento' => ['NRODOC', 'digitos'],
        'cuil' => ['CUIL', 'digitos'],
        'afiliado_ipss' => ['NROIPSS', 'referencia'],
        'domicilio' => ['DOM', 'texto'],
        'telefono' => ['TEL', 'texto'],
        'fecha_ingreso' => ['FECING', 'fecha'],
        'resolucion_ingreso' => ['RESNUM', 'texto'],
        'oficina' => ['CODOF', 'codigo'],
        'funcion' => ['FUN', 'texto'],
        'titulo' => ['TIT', 'texto'],
        'extension_horaria' => ['HORA', 'texto'],
        'categoria' => ['CAT', 'referencia'],
        'categoria_interina' => ['CATACT', 'referencia'],
        'categoria_complemento' => ['COMPLE', 'referencia'],
        'observaciones' => ['OBSER', 'texto'],
        'publicos_anios' => ['ANOREC', 'entero'],
        'publicos_meses' => ['MESREC', 'entero'],
        'publicos_dias' => ['DIAREC', 'entero'],
        'tarjeta' => ['TAGMAG', 'texto'],
        'haber_bruto' => ['INGRESOS', 'decimal'],
        'adicional' => ['ADICI', 'decimal'],
        'haber_liquido' => ['HABLIQ', 'decimal'],
        'aporte' => ['APORTE', 'texto'],
        'dias_licencia' => ['DIALIC', 'entero'],
    ];

    private const EMPLEADO_ACTIVO = [
        'codigo_postal' => ['LIC01', 'texto'],
        'contacto' => ['OBSSER', 'texto'],
        'inicio_transitoriedad' => ['FECVIG1', 'fecha'],
        'inicio_permanencia' => ['FECVIG2', 'fecha'],
        'vencimiento' => ['FECVTO', 'fecha'],
        'suboficina' => ['CODSUBOF', 'entero'],
        'funcion_observaciones' => ['AUX2', 'texto'],
        'titulo_porcentaje' => ['PORTIT', 'decimal'],
        'dedicacion_funcional' => ['LIC03', 'referencia'],
        'extension_anterior' => ['EXTHOR', 'referencia'],
        'permanencia_categoria' => ['LIC02', 'referencia'],
        'permanencia_desde' => ['PERCAT', 'fecha'],
        'permanencia_hasta' => ['PERCATFIN', 'fecha'],
        'matricula' => ['MATRIC', 'texto'],
        'privados_anios' => ['ANORECP', 'entero'],
        'privados_meses' => ['MESRECP', 'entero'],
        'privados_dias' => ['DIARECP', 'entero'],
        'publicos_observaciones' => ['OBSPUB', 'texto'],
        'privados_observaciones' => ['OBSPRIV', 'texto'],
        'obra_social' => ['OBRA', 'texto'],
        'poliza' => ['POLIZA', 'texto'],
        'aseguradora' => ['ASEG', 'texto'],
    ];

    private const EMPLEADO_PASIVO = [
        'fecha_baja' => ['FECBAJ', 'fecha'],
        'resolucion_baja' => ['RESBAJ', 'texto'],
    ];

    /** En OBSPRIV el SCO deja el cartel de la última pantalla: no es un dato. */
    private const CARTELES = ['ALTA', 'MODIFICACION O BAJA'];

    /**
     * Van primero las que arman el contexto de las demás (códigos y empleados).
     *
     * @return array<string, TablaSco>
     */
    public static function todas(): array
    {
        $tablas = [
            new TablaSco('personal_codigos', ['retasi'], ['codigo'], self::simple([
                'codigo' => ['CODIGO', 'entero'],
                'descripcion' => ['DESCRI', 'texto'],
                'tipo' => ['TIPO', 'texto'],
                'porcentaje' => ['PORCEN', 'decimal'],
                'monto' => ['MONTO', 'decimal'],
            ], 'codigo')),
            new TablaSco('personal_oficinas', ['oficina'], ['codigo', 'subcodigo'], self::simple([
                'codigo' => ['CODOF', 'codigo'],
                'subcodigo' => ['CODSUBOF', 'entero'],
                'nombre' => ['OFI', 'texto'],
                'subnombre' => ['SUBOF', 'texto'],
                'responsable' => ['EMPLADO', 'texto'],
            ], 'codigo', tieneCero: true)),
            new TablaSco('personal_categorias', ['imca'], ['categoria'], self::simple([
                'categoria' => ['CATE', 'entero'],
                'basico' => ['BASICO', 'decimal'],
                'hora_50' => ['IMPO50', 'decimal'],
                'hora_100' => ['IMPO100', 'decimal'],
                'minuto_50' => ['IMMI50', 'decimal'],
                'minuto_100' => ['IMMI100', 'decimal'],
            ], 'categoria')),
            new TablaSco('personal_tipos_inasistencia', ['codigo'], ['codigo'], self::simple([
                'codigo' => ['CODINA', 'entero'],
                'descripcion' => ['DESC', 'texto'],
            ], 'codigo')),
            new TablaSco('personal_empleados', ['demp', 'empbaj'], ['situacion', 'legajo', 'estado'], self::empleado(...)),
            new TablaSco('personal_familiares', ['asig'], ['situacion', 'legajo', 'codigo', 'documento'], self::familiar(...)),
            new TablaSco('personal_novedades', ['noreas'], ['anio', 'mes', 'situacion', 'legajo', 'codigo'], self::novedad(...)),
            new TablaSco('personal_inasistencias', ['ausen'], ['situacion', 'legajo', 'fecha', 'codigo'], self::inasistencia(...)),
            new TablaSco('personal_horas_extras', ['hsex'], ['situacion', 'legajo', 'fecha'], self::horaExtra(...)),
        ];

        return array_column($tablas, null, 'destino');
    }

    /** Tabla de códigos: se rechaza solo si falta el código. */
    private static function simple(array $mapa, string $codigo, bool $tieneCero = false): \Closure
    {
        return function (array $fila) use ($mapa, $codigo, $tieneCero): array {
            [$datos, $avisos] = self::leer($fila, $mapa + self::auditoria($fila));

            return self::resultado($datos, $avisos, ($datos[$codigo] === null || ($datos[$codigo] === 0 && ! $tieneCero)) ? 'Sin código' : null);
        };
    }

    private static function empleado(array $fila, string $origen): array
    {
        $activo = $origen === 'demp';
        [$datos, $avisos] = self::leer($fila, self::persona($fila) + self::EMPLEADO_COMUN);
        [$propios, $masAvisos] = self::leer($fila, $activo ? self::EMPLEADO_ACTIVO : self::EMPLEADO_PASIVO);

        // Siempre las mismas columnas: activos y pasivos se insertan juntos.
        $vacios = array_fill_keys([...array_keys(self::EMPLEADO_ACTIVO), 'vales', 'bono_maternal', 'licencias_adeudadas', ...array_keys(self::EMPLEADO_PASIVO)], null);
        $datos = [...$datos, 'estado' => $activo ? 'activo' : 'pasivo', ...$vacios, ...$propios];

        if ($activo) {
            $datos['vales'] = trim($fila['VALES']) === 'S';
            $datos['bono_maternal'] = trim($fila['BONMAT']) === 'S';
            $datos['licencias_adeudadas'] = self::licencias($fila);
            if (in_array($datos['privados_observaciones'], self::CARTELES, true)) {
                $datos['privados_observaciones'] = null;
            }
        }

        return self::resultado($datos, [...$avisos, ...$masAvisos], self::sinPersona($datos));
    }

    private static function familiar(array $fila, string $origen, array $contexto): array
    {
        [$datos, $avisos] = self::leer($fila, self::persona($fila) + [
            'codigo' => ['CODIGO', 'entero'],
            'documento' => ['CUIL', 'texto'],
            'nombre' => ['APYNOM', 'texto'],
            'fecha_nacimiento' => ['FECNAC', 'fecha'],
            'sexo' => ['SEXO', 'texto'],
            'escolaridad' => ['ESCOLA', 'referencia'],
            'nivel' => ['NIVEL', 'texto'],
            'grado' => ['GRADO', 'texto'],
            'ayuda_escolar' => ['AYUESC', 'referencia'],
            'monto_ayuda' => ['MONAYU', 'decimal'],
            'familia_numerosa' => ['FLINUM', 'referencia'],
            'hijo_menor' => ['HIJMEN', 'referencia'],
            'estado' => ['ESTADO', 'texto'],
            'observaciones' => ['OBSER', 'texto'],
        ]);
        $datos['documento'] ??= ''; // parte de la clave única: con null se repetiría
        $datos['inicio_escolar'] = trim($fila['INIESC']) === 'X';
        $datos['fin_escolar'] = trim($fila['FINESC']) === 'X';
        $datos['sin_empleado'] = self::sinEmpleado($datos, $contexto);

        return self::resultado($datos, $avisos, self::sinPersona($datos));
    }

    private static function novedad(array $fila, string $origen, array $contexto): array
    {
        [$datos, $avisos] = self::leer($fila, self::persona($fila) + [
            'anio' => ['ANO', 'entero'],
            'mes' => ['MES', 'entero'],
            'codigo' => ['CODIGO', 'entero'],
            'cantidad' => ['CANT', 'decimal'],
            'monto' => ['MONTO', 'decimal'],
            'vence_anio' => ['VTOANO', 'referencia'],
            'vence_mes' => ['VTOMES', 'referencia'],
            'observaciones' => ['OBSER', 'texto'],
        ]);
        $datos['sin_empleado'] = self::sinEmpleado($datos, $contexto);
        $datos['codigo_desconocido'] = ! isset($contexto['codigos'][$datos['codigo']]);

        return self::resultado($datos, $avisos, self::sinPersona($datos) ?? match (true) {
            $datos['codigo'] === 0 => 'Sin código',
            $datos['anio'] < 1990 || $datos['anio'] > 2100 || $datos['mes'] < 1 || $datos['mes'] > 12 => 'Período inválido',
            default => null,
        });
    }

    private static function inasistencia(array $fila): array
    {
        $fila['FECHA'] = sprintf('%02d/%02d/%04d', ValorSco::entero($fila['DIA']), ValorSco::entero($fila['MES']), ValorSco::entero($fila['ANO']));
        [$datos, $avisos] = self::leer($fila, self::persona($fila) + ['fecha' => ['FECHA', 'fecha'], 'codigo' => ['CODINA', 'entero']]);

        return self::resultado($datos, $avisos, self::sinPersona($datos) ?? match (true) {
            $datos['fecha'] === null => 'Fecha inválida',
            $datos['codigo'] === 0 => 'Sin código',
            default => null,
        });
    }

    private static function horaExtra(array $fila): array
    {
        [$datos, $avisos] = self::leer($fila, self::persona($fila) + [
            'fecha' => ['FECHA', 'fecha'],
            'horas_50' => ['CAN50', 'entero'],
            'horas_100' => ['CAN100', 'entero'],
            'minutos_50' => ['MIN50', 'entero'],
            'minutos_100' => ['MIN100', 'entero'],
            'importe_hora_50' => ['IMP50', 'decimal'],
            'importe_hora_100' => ['IMP100', 'decimal'],
            'importe_minuto_50' => ['IMPMI50', 'decimal'],
            'importe_minuto_100' => ['IMPMI100', 'decimal'],
        ]);

        return self::resultado($datos, $avisos, self::sinPersona($datos) ?? ($datos['fecha'] === null ? 'Fecha inválida' : null));
    }

    /**
     * Lee las columnas del mapa y avisa de las fechas imposibles, que quedan vacías.
     *
     * @param  array<string, array{string, string}>  $mapa  columna => [campo del SCO, método de ValorSco]
     * @return array{array<string, mixed>, list<string>} datos y avisos
     */
    private static function leer(array $fila, array $mapa): array
    {
        $datos = $avisos = [];
        foreach ($mapa as $columna => [$campo, $tipo]) {
            $valor = ValorSco::$tipo($fila[$campo]);
            if ($tipo === 'fecha') {
                $valor = $valor?->toDateString();
                if (ValorSco::fechaRota($fila[$campo])) {
                    $avisos[] = "Fecha rota en $campo";
                }
            }
            $datos[$columna] = $valor;
        }

        return [$datos, $avisos];
    }

    /** Columnas comunes a todo lo que es de una persona. */
    private static function persona(array $fila): array
    {
        return [
            'situacion' => ['SIT', 'texto'],
            'legajo' => ['NLEG', 'entero'],
            ...self::auditoria($fila),
        ];
    }

    /** Quién y cuándo tocó la fila en el SCO, si la tabla lo guarda. */
    private static function auditoria(array $fila): array
    {
        return array_filter([
            'operador' => isset($fila['COD']) ? ['COD', 'referencia'] : null,
            'modificado_sco' => isset($fila['FEC']) ? ['FEC', 'fecha'] : null,
        ]);
    }

    /** Días de licencia adeudados por año (LIC07 = 2007 … LIC17 = 2017), sin los ceros. */
    private static function licencias(array $fila): ?string
    {
        $dias = [];
        foreach (range(7, 17) as $anio) {
            $dias[(string) (2000 + $anio)] = ValorSco::entero($fila[sprintf('LIC%02d', $anio)]);
        }
        $dias = array_filter($dias);

        return $dias === [] ? null : json_encode($dias, JSON_THROW_ON_ERROR);
    }

    private static function sinPersona(array $datos): ?string
    {
        return $datos['situacion'] === null || $datos['legajo'] === 0 ? 'Sin situación o legajo' : null;
    }

    /** El mismo legajo en otra situación es otra persona: se busca por las dos cosas. */
    private static function sinEmpleado(array $datos, array $contexto): bool
    {
        return ! isset($contexto['empleados'][$datos['situacion'].'|'.$datos['legajo']]);
    }

    /** @return array{datos: ?array<string, mixed>, motivo: ?string, avisos: list<string>} */
    private static function resultado(array $datos, array $avisos, ?string $motivo): array
    {
        return ['datos' => $motivo === null ? $datos : null, 'motivo' => $motivo, 'avisos' => $avisos];
    }
}
