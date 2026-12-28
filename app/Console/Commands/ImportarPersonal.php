<?php

namespace App\Console\Commands;

use App\Enums\ModoPersonal;
use App\Models\PersonalImportacion;
use App\Services\Personal\Sco\ImportadorSco;
use App\Services\Personal\Sco\LectorSco;
use App\Services\Personal\VinculadorMitiv;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Trae a SiRex los datos de Personal exportados del SCO. Se puede repetir: graba solo lo que cambió.
 * La salida muestra cantidades y motivos, nunca datos de personas.
 */
class ImportarPersonal extends Command
{
    protected $signature = 'personal:importar
        {carpeta : Carpeta con los .tsv exportados de /u/personal}
        {--fecha-datos= : Fecha de los datos del SCO (AAAA-MM-DD)}
        {--servidor= : Servidor de donde salieron, por ejemplo 101}
        {--esquema= : Archivo .sql con las columnas (por defecto, create_tables_personal.sql junto a la carpeta)}
        {--simular : Muestra qué cambiaría sin grabar}';

    protected $description = 'Importa los datos de Personal (haberes) exportados del SCO';

    public function handle(ImportadorSco $importador, VinculadorMitiv $vinculador): int
    {
        if (ModoPersonal::actual() === ModoPersonal::Carga) {
            return $this->fallar('El módulo está en modo carga: importar pisaría lo que Personal cargó en SiRex.');
        }

        $fecha = $this->fechaDatos();
        if ($fecha === null) {
            return $this->fallar('Indicá --fecha-datos=AAAA-MM-DD con la fecha de los datos del SCO (no puede ser futura).');
        }
        $servidor = trim((string) $this->option('servidor'));
        if ($servidor === '' || mb_strlen($servidor) > 20) {
            return $this->fallar('Indicá --servidor con el servidor de donde salieron los datos, por ejemplo 101.');
        }

        $ultima = PersonalImportacion::ultima();
        if ($ultima !== null && $fecha->toDateString() < $ultima->fecha_datos->toDateString()) {
            return $this->fallar("Ya hay datos del SCO al {$ultima->fecha_datos->format('d/m/Y')}: una exportación más vieja los pisaría.");
        }

        $candado = Cache::lock('personal.importar', 3600);
        if (! $candado->get()) {
            return $this->fallar('Ya hay una importación en curso.');
        }

        ini_set('memory_limit', '768M');
        $simular = (bool) $this->option('simular');

        try {
            $resultado = $importador->importar(new LectorSco((string) $this->argument('carpeta'), $this->option('esquema')), $fecha, $servidor, $simular);
        } catch (QueryException $e) {
            // El mensaje completo trae la fila con datos personales: ni a la consola ni al log.
            $columna = preg_match("/(?:column|for key) '([\w.]+)'/", (string) ($e->errorInfo[2] ?? ''), $m) ? ", {$m[1]}" : '';

            return $this->fallar("No se grabó nada: falló la base de datos (error {$e->getCode()}$columna).");
        } catch (RuntimeException $e) {
            return $this->fallar($e->getMessage());
        } finally {
            $candado->release();
        }

        $this->mostrar($resultado, $importador->motivos());
        $this->info($simular ? 'Simulación: no se grabó nada.' : "Importado. Datos del SCO al {$fecha->format('d/m/Y')} ($servidor).");
        if (! $simular) {
            $this->vincular($vinculador);
        }

        return self::SUCCESS;
    }

    /** Los datos ya están grabados: si mitiv no responde, se avisa y se reintenta en la próxima importación. */
    private function vincular(VinculadorMitiv $vinculador): void
    {
        try {
            $r = $vinculador->vincular();
            $this->info("Vinculados con mitiv: {$r['vinculados']}. Sin vínculo: {$r['sin_vinculo']}.");
        } catch (Throwable $e) {
            report($e);
            $this->warn('No se pudo vincular con mitiv: los vínculos quedan como estaban.');
        }
    }

    private function fechaDatos(): ?CarbonImmutable
    {
        $texto = (string) $this->option('fecha-datos');
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $p) || ! checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
            return null;
        }
        $fecha = CarbonImmutable::parse($texto);

        return $fecha->isFuture() ? null : $fecha;
    }

    private function mostrar(array $resultado, array $motivos): void
    {
        $this->table(
            ['Tabla', 'Altas', 'Cambios', 'Bajas', 'Iguales', 'Rechazadas', 'Avisos'],
            array_map(fn (string $tabla, array $r) => [$tabla, ...array_values($r)], array_keys($resultado), $resultado),
        );

        $vacias = array_keys(array_filter($resultado, fn (array $r) => $r['altas'] + $r['cambios'] + $r['iguales'] === 0));
        if ($vacias !== []) {
            $this->warn('Tablas sin ninguna fila: '.implode(', ', $vacias).'. Revisá que la exportación esté completa.');
        }

        $filas = [];
        foreach ($motivos as $tabla => $porMotivo) {
            foreach ($porMotivo as $motivo => $cantidad) {
                $filas[] = [$tabla, $motivo, $cantidad];
            }
        }
        if ($filas !== []) {
            $this->line('Filas rechazadas o con un dato vacío (detalle en personal_rechazos):');
            $this->table(['Tabla del SCO', 'Motivo', 'Cantidad'], $filas);
        }
    }

    private function fallar(string $mensaje): int
    {
        $this->error($mensaje);

        return self::FAILURE;
    }
}
