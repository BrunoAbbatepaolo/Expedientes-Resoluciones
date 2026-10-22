<?php

namespace App\Livewire;

use Livewire\Attributes\On;
use Livewire\Component;

class EntrantesBadge extends Component
{
    /** 'expedientes' (pases internos de expedientes) o 'resoluciones' (bandeja de resoluciones). */
    public string $de = 'expedientes';

    /**
     * 'contador': número junto al subítem (Entrantes / Bandeja).
     * 'grupo': en el ítem del menú (se ve con el grupo plegado o en la barra de íconos) y avisa con un toast
     * cuando llega algo nuevo. Va una sola por tipo, así el aviso no sale repetido.
     */
    public string $variante = 'contador';

    /** La bandeja avisa al aceptar, rechazar o cancelar: el número se actualiza sin esperar al sondeo. */
    #[On('bandeja-actualizada')]
    public function actualizar(): void {}

    public function render()
    {
        $usuario = auth()->user();
        $count = match (true) {
            $usuario === null => 0,
            $this->de === 'resoluciones' => $usuario->resolucionesEntrantesCount(),
            default => $usuario->pasesPendientesCount(),
        };

        if ($this->variante === 'grupo') {
            $this->avisarSiLlegoAlgo($count);
        }

        return view('livewire.entrantes-badge', ['count' => $count]);
    }

    /**
     * Compara con lo último que vio en esta sesión (sobrevive a la navegación entre pantallas): si subió, toast.
     * La primera vez solo se anota, para no avisar al entrar de lo que ya estaba.
     */
    private function avisarSiLlegoAlgo(int $count): void
    {
        $clave = "entrantes_vistos.{$this->de}";
        $antes = session($clave);
        session([$clave => $count]);

        if ($antes === null || $count <= $antes) {
            return;
        }

        $nuevas = $count - $antes;
        $resoluciones = $this->de === 'resoluciones';
        $this->dispatch('toast',
            type: 'aviso',
            titulo: $resoluciones
                ? ($nuevas === 1 ? 'Llegó una resolución' : "Llegaron {$nuevas} resoluciones")
                : ($nuevas === 1 ? 'Llegó un expediente' : "Llegaron {$nuevas} expedientes"),
            message: $resoluciones ? 'Está en tu bandeja, esperando que la recibas.' : 'Está en tus entrantes, esperando que lo recibas.',
            url: route($resoluciones ? 'resoluciones.bandeja' : 'expedientes.entrantes'),
            accion: $resoluciones ? 'Ver bandeja' : 'Ver entrantes',
            timer: 9000,
        );
    }
}
