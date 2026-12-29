<?php

namespace Tests\Support;

/** Arma una carpeta con la forma de una exportación de /u/personal, con datos inventados. */
class ExportacionScoFalsa
{
    /** Columnas de cada tabla del SCO, en el orden de la exportación. */
    public const COLUMNAS = [
        'demp' => 'RECNUM SIT NLEG APYNOM FECNAC ESTCIV DOM TEL NRODOC FECING NROIPSS RESNUM CAT FUN CODOF TIT OBSER HORA SEX REMU TIPDOC DIALIC ANOREC MESREC DIAREC CATDES CUIL COD FEC INGRESOS APORTE CATACT ADICI HABLIQ TAGMAG EXTHOR LIC08 LIC01 LIC02 LIC03 PORTIT LIC04 FECVTO VALES OBSSER OBRA BONMAT POLIZA LIC05 DENAFJP LIC06 MATRIC LIC07 COMPLE FECVIG1 FECVIG2 ASEG LIC09 LIC10 LIC11 LIC12 LIC13 ANORECP MESRECP DIARECP LIC14 LIC15 LIC16 LIC17 PERCAT PERCATFIN AUX1 AUX2 OBSPUB OBSPRIV FECHAUX CODSUBOF NUM1',
        'empbaj' => 'RECNUM SIT NLEG APYNOM FECNAC ESTCIV DOM TEL NRODOC FECING NROIPSS RESNUM CAT FUN CODOF TIT OBSER HORA SEX TIPDOC DIALIC ANOREC MESREC DIAREC CUIL COD FEC INGRESOS APORTE ADICI HABLIQ TAGMAG FECBAJ RESBAJ CATACT COMPLE',
        'noreas' => 'RECNUM SIT NLEG ANO MES CANT MONTO CODIGO VTOANO VTOMES COD FEC OBSER',
        'asig' => 'RECNUM SIT NLEG CODIGO CUIL APYNOM FECNAC SEXO ESCOLA COD FEC NIVEL GRADO FLINUM HIJMEN INIESC FINESC AYUESC MONAYU ESTADO OBSER',
        'retasi' => 'RECNUM CODIGO DESCRI TIPO COD FEC PORCEN MONTO',
        'oficina' => 'RECNUM CODOF OFI CODSUBOF SUBOF EMPLADO',
        'imca' => 'RECNUM CATE IMPO50 IMPO100 IMMI50 IMMI100 BASICO',
        'codigo' => 'RECNUM CODINA DESC',
        'ausen' => 'RECNUM SIT NLEG APYNOM DIA MES ANO CODINA COD FEC',
        'hsex' => 'RECNUM SIT NLEG CAN50 CAN100 FECHA MIN50 MIN100 IMP50 IMP100 IMPMI50 IMPMI100 COD FEC',
    ];

    /**
     * Las columnas que no se indican van vacías; las tablas que no se indican, sin filas.
     *
     * @param  array<string, list<array<string, string>>>  $tablas
     * @return string carpeta de los .tsv (el esquema queda un nivel arriba, como en la exportación real)
     */
    public static function crear(array $tablas): string
    {
        $base = sys_get_temp_dir().'/sco-'.bin2hex(random_bytes(6));
        mkdir($base.'/clean_personal', 0700, true);
        register_shutdown_function(static function () use ($base): void {
            array_map('unlink', [...glob($base.'/clean_personal/*') ?: [], ...glob($base.'/*.sql') ?: []]);
            @rmdir($base.'/clean_personal');
            @rmdir($base);
        });

        $esquema = '';
        foreach (self::COLUMNAS as $tabla => $columnas) {
            $columnas = explode(' ', $columnas);
            $esquema .= "CREATE TABLE IF NOT EXISTS `$tabla` (\n".implode(",\n", array_map(fn ($c) => "  `$c` TEXT", $columnas))."\n) ROW_FORMAT=DYNAMIC;\n\n";
            $lineas = '';
            foreach ($tablas[$tabla] ?? [] as $i => $fila) {
                $fila += ['RECNUM' => (string) ($i + 1)];
                $lineas .= implode("\t", array_map(fn ($c) => $fila[$c] ?? '', $columnas))."\n";
            }
            file_put_contents("$base/clean_personal/$tabla.tsv", $lineas);
        }
        file_put_contents($base.'/create_tables_personal.sql', $esquema);

        return $base.'/clean_personal';
    }
}
