<?php

namespace App\Http\Controllers\Personal;

use App\Enums\ModoPersonal;
use App\Http\Controllers\Controller;
use App\Models\PersonalAcceso;
use App\Models\PersonalFamiliar;
use App\Models\PersonalNovedad;
use App\Services\Personal\Reportes\Catalogo;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Filtros;
use App\Services\Personal\Reportes\Motor;
use App\Services\Personal\Reportes\Reporte;
use App\Services\Rrhh\Hora;
use App\Support\Csv;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/** Un reporte de Personal (haberes): hoja A4 para imprimir o, con ?formato=csv, planilla para Excel. */
class ReporteController extends Controller
{
    /** Más filas traban el navegador; el CSV las trae todas. */
    private const FILAS_EN_LA_HOJA = 5000;

    public function __invoke(Request $request, string $reporte, Motor $motor): Response
    {
        abort_unless(ModoPersonal::actual()->visible(), 404);
        abort_unless((bool) $request->user()->permiso('personal_ver'), 403);
        $definicion = Catalogo::buscar($reporte) ?? abort(404);
        $csv = $request->query('formato') === 'csv';
        abort_if($csv && ! $request->user()->permiso('exportar_listados'), 403);

        try {
            $filtros = Filtros::validar($definicion, $request->query());
            $resultado = $motor->ejecutar($definicion, $filtros, $this->texto($request, 'orden'), $this->texto($request, 'agrupar'),
                explode(',', $this->texto($request, 'columnas') ?? ''), $csv ? null : self::FILAS_EN_LA_HOJA);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        $this->registrarAcceso($request, $definicion, $filtros);

        if ($csv) {
            return $this->csv($reporte, $resultado);
        }

        return response()->view('personal.reporte', $resultado + [
            'titulo' => $definicion->titulo,
            'subtitulo' => $this->descripcion($filtros),
            'conFecha' => in_array('referencia', $definicion->filtros, true),
        ]);
    }

    /** Pedir un legajo es como abrir su ficha: queda registrado. El mismo número en otra situación es otra persona. */
    private function registrarAcceso(Request $request, Reporte $reporte, array $filtros): void
    {
        if (! isset($filtros['legajo'])) {
            return;
        }

        // La misma tabla que lee el reporte: hay legajos con familiares y sin novedades.
        $modelo = match ($reporte->fuente) {
            'novedades' => PersonalNovedad::class,
            'familiares' => PersonalFamiliar::class,
            default => throw new LogicException("Falta registrar el acceso por legajo en «{$reporte->fuente}»."),
        };
        $situaciones = $modelo::query()->where('legajo', (int) $filtros['legajo'])
            ->when(isset($filtros['situacion']), fn ($q) => $q->where('situacion', $filtros['situacion']))
            ->distinct()->pluck('situacion');
        foreach ($situaciones as $situacion) {
            PersonalAcceso::create(['user_id' => $request->user()->id, 'situacion' => $situacion, 'legajo' => (int) $filtros['legajo']]);
        }
    }

    private function texto(Request $request, string $campo): ?string
    {
        $valor = $request->query($campo);

        return is_string($valor) ? $valor : null;
    }

    /** Los filtros elegidos, en palabras: la hoja impresa tiene que decir qué incluye. */
    private function descripcion(array $filtros): string
    {
        unset($filtros['referencia']);

        return collect($filtros)->map(function (string $valor, string $filtro) {
            [$etiqueta, $tipo] = Filtros::DEFINICIONES[$filtro];

            return "$etiqueta: ".match ($tipo) {
                'lista' => Filtros::opciones($filtro)[$valor],
                'fecha' => Columnas::fecha($valor),
                default => $valor,
            };
        })->implode(' · ');
    }

    private function csv(string $reporte, array $resultado): Response
    {
        return response()->streamDownload(function () use ($resultado) {
            $agrupado = isset($resultado['grupos'][0]['titulo']);
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [...($agrupado ? ['Grupo'] : []), ...array_values($resultado['columnas'])], ';', escape: '');
            foreach ($resultado['grupos'] as $grupo) {
                foreach ($grupo['filas'] as $fila) {
                    // El importe va como número (puede ser negativo); el texto, protegido.
                    $celdas = array_map(fn ($v) => is_float($v) ? number_format($v, 2, ',', '') : Csv::celda($v), $fila);
                    fputcsv($salida, [...($agrupado ? [Csv::celda($grupo['titulo'])] : []), ...$celdas], ';', escape: '');
                }
            }
            fclose($salida);
        }, "personal-$reporte-".Hora::hoy()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
