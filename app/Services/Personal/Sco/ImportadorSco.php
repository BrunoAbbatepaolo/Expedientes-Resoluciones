<?php

namespace App\Services\Personal\Sco;

use App\Exceptions\ImportacionDetenida;
use App\Models\PersonalImportacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Pasa una exportación del SCO a las tablas personal_*: lee todo, compara con lo guardado y graba solo las
 * diferencias, en una transacción. Repetirla no duplica ni cambia los id.
 *
 * Usa el query builder y no los modelos: son cientos de miles de filas y no van una por una a la auditoría; el
 * resumen de cada corrida queda en personal_importaciones.
 */
final class ImportadorSco
{
    private const LOTE = 500;

    /** @var array<string, array<string, int>> */
    private array $motivos = [];

    /**
     * @return array<string, array{altas: int, cambios: int, bajas: int, iguales: int, rechazadas: int, avisos: int}> por tabla de destino
     *
     * @throws ImportacionDetenida si una tabla viene vacía o perdió demasiadas filas
     */
    public function importar(LectorSco $lector, CarbonImmutable $fechaDatos, string $servidor, bool $simular = false): array
    {
        $this->motivos = [];
        $contexto = ['empleados' => [], 'codigos' => []];
        $resultado = $planes = $rechazos = [];

        foreach (TablasSco::todas() as $destino => $tabla) {
            [$filas, $propios] = $this->leer($lector, $tabla, $contexto);
            $planes[$destino] = $plan = $this->comparar($tabla, $filas);
            $gravedades = array_count_values(array_column($propios, 'gravedad'));
            $resultado[$destino] = [
                'altas' => count($plan['altas']),
                'cambios' => count($plan['cambios']),
                'bajas' => count($plan['bajas']),
                'iguales' => $plan['iguales'],
                'rechazadas' => $gravedades['rechazada'] ?? 0,
                'avisos' => $gravedades['aviso'] ?? 0,
            ];
            array_push($rechazos, ...$propios);
        }

        foreach ($rechazos as $r) {
            $this->motivos[$r['tabla']][$r['motivo']] = ($this->motivos[$r['tabla']][$r['motivo']] ?? 0) + 1;
        }

        if (! $simular) {
            $this->base()->transaction(fn () => $this->grabar($planes, $rechazos, $resultado, $fechaDatos, $servidor));
        }

        return $resultado;
    }

    /** @return array<string, array<string, int>> tabla del SCO => motivo => cantidad, de la última corrida */
    public function motivos(): array
    {
        return $this->motivos;
    }

    /**
     * Lee y convierte los orígenes de una tabla. Las filas quedan como JSON (de ahí sale la huella): convertidas y
     * en memoria ocupan varias veces más.
     *
     * @return array{array<string, string>, list<array{tabla: string, linea: int, motivo: string, gravedad: string, fila: string}>} filas por clave, y rechazos
     */
    private function leer(LectorSco $lector, TablaSco $tabla, array &$contexto): array
    {
        $filas = $rechazos = [];

        foreach ($tabla->origenes as $origen) {
            foreach ($lector->filas($origen) as ['linea' => $linea, 'fila' => $fila, 'cruda' => $cruda]) {
                $r = $fila === null
                    ? ['datos' => null, 'motivo' => 'Cantidad de columnas distinta', 'avisos' => []]
                    : ($tabla->convertir)($fila, $origen, $contexto);
                $motivo = $r['motivo'];

                if ($motivo === null) {
                    $clave = self::clave($tabla, $r['datos']);
                    if (isset($filas[$clave])) {
                        $motivo = 'Clave repetida';
                    } else {
                        $filas[$clave] = json_encode($r['datos'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                        if ($tabla->destino === 'personal_empleados') {
                            $contexto['empleados'][$r['datos']['situacion'].'|'.$r['datos']['legajo']] = true;
                        } elseif ($tabla->destino === 'personal_codigos') {
                            $contexto['codigos'][$r['datos']['codigo']] = true;
                        }
                    }
                }

                // De una fila rechazada alcanza con el motivo del rechazo.
                foreach ($motivo !== null ? [$motivo] : $r['avisos'] as $texto) {
                    $rechazos[] = ['tabla' => $origen, 'linea' => $linea, 'motivo' => $texto, 'gravedad' => $motivo !== null ? 'rechazada' : 'aviso', 'fila' => $cruda];
                }
            }
        }

        return [$filas, $rechazos];
    }

    /**
     * @param  array<string, string>  $filas
     * @return array{altas: list<string>, cambios: array<int, string>, bajas: list<int>, iguales: int} altas y cambios en JSON; cambios por id
     */
    private function comparar(TablaSco $tabla, array $filas): array
    {
        $guardadas = [];
        foreach ($this->base()->table($tabla->destino)->select(['id', 'huella', ...$tabla->clave])->orderBy('id')->cursor() as $g) {
            $guardadas[self::clave($tabla, (array) $g)] = $g->id.':'.$g->huella;
        }

        $this->controlarCantidad($tabla, $guardadas, $filas);

        $altas = $cambios = [];
        $iguales = 0;
        foreach ($filas as $clave => $json) {
            if (! isset($guardadas[$clave])) {
                $altas[] = $json;

                continue;
            }
            [$id, $huella] = explode(':', $guardadas[$clave]);
            $huella === md5($json) ? $iguales++ : $cambios[(int) $id] = $json;
            unset($guardadas[$clave]);
        }

        return ['altas' => $altas, 'cambios' => $cambios, 'bajas' => array_values(array_map('intval', $guardadas)), 'iguales' => $iguales];
    }

    /**
     * Frena si la exportación parece cortada. Activos y pasivos se cuentan aparte (son dos archivos): juntos, los
     * pasivos taparían un demp.tsv incompleto.
     *
     * @param  array<string, string>  $guardadas
     * @param  array<string, string>  $filas
     *
     * @throws ImportacionDetenida
     */
    private function controlarCantidad(TablaSco $tabla, array $guardadas, array $filas): void
    {
        $porGrupo = fn (array $claves): array => array_count_values(array_map(
            fn (int|string $clave) => count($tabla->origenes) > 1 ? mb_strtolower(substr((string) strrchr((string) $clave, '|'), 1)) : '',
            array_keys($claves),
        ));
        $trae = $porGrupo($filas);

        foreach ($porGrupo($guardadas) as $grupo => $antes) {
            $ahora = $trae[$grupo] ?? 0;
            // Hasta 5 filas menos es una baja normal: en una tabla de 15 filas, una sola ya pasa el 5 %.
            if ($ahora === 0 || $antes - $ahora > max(5, $antes * 0.05)) {
                $cual = trim("{$tabla->destino} $grupo");
                throw new ImportacionDetenida("$cual: había $antes filas y la exportación trae $ahora. No se grabó nada; revisá que la exportación esté completa.");
            }
        }
    }

    private function grabar(array $planes, array $rechazos, array $resultado, CarbonImmutable $fechaDatos, string $servidor): void
    {
        $ahora = now()->toDateTimeString();

        foreach ($planes as $destino => $plan) {
            foreach (array_chunk($plan['bajas'], self::LOTE) as $ids) {
                $this->base()->table($destino)->whereIn('id', $ids)->delete();
            }
            foreach ($plan['cambios'] as $id => $json) {
                $this->base()->table($destino)->where('id', $id)->update(self::fila($json) + ['updated_at' => $ahora]);
            }
            foreach (array_chunk($plan['altas'], self::LOTE) as $lote) {
                $this->base()->table($destino)->insert(array_map(fn (string $json) => self::fila($json) + ['created_at' => $ahora, 'updated_at' => $ahora], $lote));
            }
        }

        $importacion = PersonalImportacion::create([
            'servidor' => $servidor,
            'fecha_datos' => $fechaDatos,
            'user_id' => Auth::id(),
            'resultado' => $resultado,
            'avisos' => $this->motivos,
        ]);

        $this->base()->table('personal_rechazos')->delete();
        foreach (array_chunk($rechazos, self::LOTE) as $lote) {
            $this->base()->table('personal_rechazos')->insert(array_map(fn (array $r) => ['importacion_id' => $importacion->id] + $r, $lote));
        }
    }

    /** @return array<string, mixed> */
    private static function fila(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR) + ['huella' => md5($json)];
    }

    /** En mayúsculas porque el índice único de MySQL no distingue mayúsculas. */
    private static function clave(TablaSco $tabla, array $datos): string
    {
        return mb_strtoupper(implode('|', array_map(fn (string $c) => $datos[$c], $tabla->clave)));
    }

    private function base(): Connection
    {
        return DB::connection('mysql_admin');
    }
}
