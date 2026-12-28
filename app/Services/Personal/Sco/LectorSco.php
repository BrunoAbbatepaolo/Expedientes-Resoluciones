<?php

namespace App\Services\Personal\Sco;

use Generator;
use RuntimeException;

/**
 * Lee una exportación de /u/personal: un .tsv por tabla (UTF-8, sin encabezado) y un .sql con los CREATE TABLE,
 * de donde salen los nombres y el orden de las columnas.
 */
final class LectorSco
{
    /** @var array<string, list<string>> */
    private array $columnas = [];

    private readonly string $esquema;

    public function __construct(private readonly string $carpeta, ?string $esquema = null)
    {
        $this->esquema = $esquema ?? dirname(rtrim($carpeta, '/\\')).'/create_tables_personal.sql';
        if (! is_file($this->esquema)) {
            throw new RuntimeException("No se encontró el esquema de la exportación: {$this->esquema}");
        }

        preg_match_all('/CREATE TABLE IF NOT EXISTS `(\w+)` \((.*?)\n\)/s', (string) file_get_contents($this->esquema), $tablas, PREG_SET_ORDER);
        foreach ($tablas as [, $tabla, $cuerpo]) {
            preg_match_all('/^\s*`(\w+)`/m', $cuerpo, $columnas);
            $this->columnas[$tabla] = $columnas[1];
        }
    }

    /**
     * No usa fgetcsv: los textos del SCO traen comillas sueltas.
     *
     * @return Generator<int, array{linea: int, fila: ?array<string, string>, cruda: string}> 'fila' es null si la
     *                                                                                        cantidad de columnas no coincide
     */
    public function filas(string $tabla): Generator
    {
        $columnas = $this->columnas[$tabla] ?? throw new RuntimeException("El esquema {$this->esquema} no tiene la tabla $tabla");
        $archivo = $this->carpeta."/$tabla.tsv";
        if (! is_file($archivo) || ! ($puntero = fopen($archivo, 'rb'))) {
            throw new RuntimeException("No se encontró el archivo de la exportación: $archivo");
        }

        try {
            for ($linea = 1; ($cruda = fgets($puntero)) !== false; $linea++) {
                $cruda = rtrim($cruda, "\r\n");
                if (! mb_check_encoding($cruda, 'UTF-8')) {
                    throw new RuntimeException("$archivo no está en UTF-8 (línea $linea)");
                }
                $valores = explode("\t", $cruda);

                yield [
                    'linea' => $linea,
                    'fila' => count($valores) === count($columnas) ? array_combine($columnas, $valores) : null,
                    'cruda' => $cruda,
                ];
            }
        } finally {
            fclose($puntero);
        }
    }
}
