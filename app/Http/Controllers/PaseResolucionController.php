<?php

namespace App\Http\Controllers;

use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Services\Resoluciones\CircuitoPases;
use App\Traits\AuthorizesOficina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Botones "Recibir" / "Rechazar" / "Marcar resuelta" de la hoja de la resolución (resoluciones.imprimir), para la oficina
 * a la que se la pasaron: lo mismo que Aceptar / Rechazar / Finalizar de la bandeja, sin volver a ella.
 */
class PaseResolucionController extends Controller
{
    use AuthorizesOficina;

    private const ACCIONES = [
        'recibir' => 'Recibida: quedó en los pendientes de tu oficina.',
        'rechazar' => 'Rechazada: vuelve a la oficina que la envió.',
        'resolver' => 'Marcada como resuelta: salió de tus pendientes.',
        'recibir-resolver' => 'Recibida y marcada como resuelta.',
    ];

    public function __invoke(Request $request, Resolucion $resolucion, string $accion, CircuitoPases $circuito): RedirectResponse
    {
        abort_unless(config('sirex.pases_resoluciones') && isset(self::ACCIONES[$accion]), 404);
        $this->autorizarResolucion($resolucion, 'resolucion_ver');

        $usuario = auth()->user();
        $oficinaId = CircuitoPases::oficinaReceptoraDe($usuario);
        $pase = $oficinaId ? ResolucionPase::query()->where('resolucion_id', $resolucion->id)->porAtenderDe($oficinaId)->latest('id')->first() : null;

        $volver = redirect()->route('resoluciones.imprimir', $resolucion);
        if (! $pase) {
            return $volver->with('pase_error', 'Esta resolución ya no está en las entrantes ni en los pendientes de tu oficina.');
        }

        try {
            match ($accion) {
                'recibir' => $circuito->aceptar($pase, null, $usuario),
                'rechazar' => $circuito->rechazar($pase, (string) $request->input('motivo', ''), $usuario),
                'resolver' => $circuito->finalizar($pase, $usuario),
                'recibir-resolver' => $circuito->aceptarYFinalizar($pase, $usuario),
            };
        } catch (\DomainException $e) {
            return $volver->with('pase_error', $e->getMessage());
        }

        if ($accion === 'rechazar') {
            return redirect()->route('resoluciones.bandeja')->with('pase_ok', self::ACCIONES[$accion]);
        }

        return $volver->with('pase_ok', self::ACCIONES[$accion]);
    }
}
