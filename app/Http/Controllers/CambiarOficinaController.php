<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Selector de oficina (multi-oficina): fija desde qué oficina actúa el usuario por el resto de la sesión.
 * Solo acepta oficinas a las que pertenece; el resto se ignora.
 */
class CambiarOficinaController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $oficina = (int) $request->input('oficina');
        abort_unless(in_array($oficina, $usuario->oficinasIds(), true), 403);

        $anterior = $usuario->oficinaAsignadaId();
        $request->session()->put(User::SESION_OFICINA, $oficina);
        // Los avisos de "llegó algo" comparan con lo visto en la sesión: con otra oficina se empieza de cero.
        $request->session()->forget('entrantes_vistos');

        if ($anterior !== $oficina) {
            Audit::registrar($usuario, 'cambio_oficina', ['oficina_id' => $anterior], ['oficina_id' => $oficina]);
        }

        // Volver a la misma pantalla, salvo que sea una ficha de otra oficina: al panel.
        return redirect()->to(url()->previous() ?: route('dashboard'));
    }
}
