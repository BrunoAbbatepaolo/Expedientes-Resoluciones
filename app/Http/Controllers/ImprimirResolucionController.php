<?php

namespace App\Http\Controllers;

use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Services\Resoluciones\Documento;
use App\Traits\AuthorizesOficina;
use Illuminate\Contracts\View\View;
use Mews\Purifier\Facades\Purifier;

/**
 * Resolución lista para imprimir o "Guardar como PDF". Las de "Plantilla completa" se vuelven a armar desde
 * su tipo y sus datos (con el diseño del prototipo); las demás muestran el HTML guardado (ya saneado).
 */
class ImprimirResolucionController extends Controller
{
    use AuthorizesOficina;

    public function __invoke(Resolucion $resolucion): View
    {
        $this->autorizarResolucion($resolucion, 'resolucion_ver');

        /** @var array{campos?: array<string, mixed>, articulos_quitados?: list<int>, personalizado?: bool}|null $datos cast 'array' del modelo */
        $datos = $resolucion->datos;
        $conPrototipo = $resolucion->tipo && is_array($datos) && Documento::existe($resolucion->tipo);

        $html = match (true) {
            // Personalizado sobre el documento: estilos del prototipo + el texto editado (saneado). Rutas relativas
            // también acá: las guardadas antes de pasarlas al guardar tienen los logos en URL absoluta y el Purifier los quita.
            $conPrototipo && ! empty($datos['personalizado']) => Documento::estilos($resolucion->tipo)
                .Purifier::clean(Documento::rutasRelativas((string) $resolucion->plantilla), 'resolucion'),
            // Documento fijo guardado al crear; las anteriores a esa columna se arman de nuevo desde sus datos.
            $conPrototipo && $resolucion->documento_html => $resolucion->documento_html,
            $conPrototipo => Documento::html($resolucion->tipo, (array) ($datos['campos'] ?? []), array_map('intval', $datos['articulos_quitados'] ?? [])),
            default => Purifier::clean((string) $resolucion->plantilla),
        };

        return view('resoluciones.imprimir', [
            'resolucion' => $resolucion,
            'html' => $html,
            'conPrototipo' => $conPrototipo,
            'pase' => $this->paseParaAtender($resolucion),
        ]);
    }

    /** Si se la pasaron a la oficina y falta recibirla o resolverla, la hoja muestra esos botones. */
    private function paseParaAtender(Resolucion $resolucion): ?ResolucionPase
    {
        $usuario = auth()->user();
        if (! config('sirex.pases_resoluciones') || ! $usuario->permiso('resolucion_editar')) {
            return null;
        }
        $oficinaId = $usuario->oficinaIdPara('resolucion_editar');

        return $oficinaId ? ResolucionPase::query()->where('resolucion_id', $resolucion->id)
            ->porAtenderDe($oficinaId)->with('oficinaOrigen')->latest('id')->first() : null;
    }
}
