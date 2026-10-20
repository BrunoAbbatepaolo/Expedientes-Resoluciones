<?php

namespace App\Livewire;

use Livewire\Attributes\On;
use Livewire\Component;

class EntrantesBadge extends Component
{
    /** 'expedientes' (pases internos de expedientes) o 'resoluciones' (bandeja de resoluciones). */
    public string $de = 'expedientes';

    /** La bandeja avisa al aceptar, rechazar o cancelar: el número se actualiza sin esperar al sondeo. */
    #[On('bandeja-actualizada')]
    public function actualizar(): void {}

    public function render()
    {
        $usuario = auth()->user();

        return view('livewire.entrantes-badge', [
            'count' => match (true) {
                $usuario === null => 0,
                $this->de === 'resoluciones' => $usuario->resolucionesEntrantesCount(),
                default => $usuario->pasesPendientesCount(),
            },
        ]);
    }
}
