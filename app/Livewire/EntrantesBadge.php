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
        // En resoluciones también cuentan las rechazadas: la oficina que las envió tiene que corregirlas o reenviarlas.
        ['entrantes' => $entrantes, 'rechazadas' => $rechazadas] = match (true) {
            $usuario === null => ['entrantes' => 0, 'rechazadas' => 0],
            $this->de === 'resoluciones' => $usuario->resolucionesPorAtender(),
            default => ['entrantes' => $usuario->pasesPendientesCount(), 'rechazadas' => 0],
        };

        if ($this->variante === 'grupo') {
            $this->avisarEntrantes($entrantes);
            if ($this->de === 'resoluciones') {
                $this->avisarRechazadas($rechazadas);
            }
        }

        return view('livewire.entrantes-badge', ['count' => $entrantes + $rechazadas]);
    }

    private function avisarEntrantes(int $count): void
    {
        $nuevas = $this->nuevasDesdeLaUltimaVez($this->de, $count);
        if ($nuevas === 0) {
            return;
        }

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

    private function avisarRechazadas(int $count): void
    {
        $nuevas = $this->nuevasDesdeLaUltimaVez('rechazadas', $count);
        if ($nuevas === 0) {
            return;
        }

        $this->dispatch('toast',
            type: 'warning',
            titulo: $nuevas === 1 ? 'Te rechazaron una resolución' : "Te rechazaron {$nuevas} resoluciones",
            message: 'Mirá el motivo en tu bandeja: corregila y reenviala.',
            url: route('resoluciones.bandeja', ['tab' => 'rechazadas']),
            accion: 'Ver rechazadas',
            timer: 12000,
        );
    }

    /**
     * Compara con lo último que vio en esta sesión (sobrevive a la navegación entre pantallas) y devuelve cuántas
     * hay de más. La primera vez solo se anota, para no avisar al entrar de lo que ya estaba.
     */
    private function nuevasDesdeLaUltimaVez(string $clave, int $count): int
    {
        $clave = "entrantes_vistos.{$clave}";
        $antes = session($clave);
        session([$clave => $count]);

        return $antes === null || $count <= $antes ? 0 : $count - $antes;
    }
}
