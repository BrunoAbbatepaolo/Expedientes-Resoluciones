<?php

namespace App\Livewire\Personal\Concerns;

use App\Enums\ModoPersonal;

/** Acceso a las pantallas de Personal (haberes): módulo prendido y personal_ver. */
trait SoloPersonal
{
    /** En cada pedido, no solo al entrar: pueden apagar el módulo o quitar el permiso con la pantalla abierta. */
    public function bootSoloPersonal(): void
    {
        abort_unless(ModoPersonal::actual()->visible(), 404);
        abort_unless((bool) auth()->user()?->permiso('personal_ver'), 403);
    }
}
