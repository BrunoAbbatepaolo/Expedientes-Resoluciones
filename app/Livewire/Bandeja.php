<?php

namespace App\Livewire;

use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Services\Resoluciones\CircuitoPases;
use App\Services\Resoluciones\Numeracion;
use App\Traits\AuthorizesOficina;
use App\Traits\NotificaUi;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Bandeja de resoluciones de la oficina (docs/plan-pases-resoluciones-expedientes.md):
 * Entrantes (aceptar / rechazar), Pendientes (aceptadas, por trabajar), Rechazadas (las que envió la oficina y
 * le devolvieron: corregir y reenviar) y Enviados (constancia de lo que salió).
 */
#[Title('Bandeja de resoluciones')]
class Bandeja extends Component
{
    use AuthorizesOficina;
    use NotificaUi;
    use WithPagination;

    private const TABS = ['entrantes', 'pendientes', 'rechazadas', 'enviados'];

    #[Url(except: 'entrantes')]
    public string $tab = 'entrantes';

    /** Pase que se está rechazando (el modal pide el motivo). */
    #[Locked]
    public ?int $rechazandoId = null;

    public string $motivoRechazo = '';

    /** Pase que la oficina numeradora está numerando (el modal pide el número). */
    #[Locked]
    public ?int $numerandoId = null;

    public string $numeroAsignado = '';

    public function mount(): void
    {
        abort_unless(config('sirex.pases_resoluciones'), 404);
        $this->autorizarPermiso('resolucion_ver');
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'entrantes';
        }
    }

    public function updatingTab(): void
    {
        $this->resetPage();
    }

    public function aceptar(int $id, CircuitoPases $circuito): void
    {
        $this->accion(fn () => $circuito->aceptar($this->pase($id), null, auth()->user()), 'Resolución aceptada: quedó en tus pendientes.');
    }

    public function abrirRechazo(int $id): void
    {
        $this->pase($id);
        $this->rechazandoId = $id;
        $this->motivoRechazo = '';
        $this->resetErrorBag();
    }

    public function cerrarRechazo(): void
    {
        $this->rechazandoId = null;
    }

    public function rechazar(CircuitoPases $circuito): void
    {
        if (! $this->rechazandoId) {
            return;
        }

        $this->resetErrorBag();
        try {
            $circuito->rechazar($this->pase($this->rechazandoId), $this->motivoRechazo, auth()->user());
        } catch (\DomainException $e) {
            $this->addError('motivoRechazo', $e->getMessage());

            return;
        }

        $this->rechazandoId = null;
        $this->dispatch('bandeja-actualizada');
        $this->toast('success', 'Resolución rechazada: vuelve a la oficina que la envió.');
    }

    public function cancelar(int $id, CircuitoPases $circuito): void
    {
        $this->accion(fn () => $circuito->cancelar($this->pase($id), auth()->user()), 'Pase cancelado.');
    }

    /** Rechazada: se vuelve a enviar a la misma oficina, con el mismo motivo (antes se puede corregir). */
    public function reenviar(int $id, CircuitoPases $circuito): void
    {
        $this->accion(function () use ($id, $circuito) {
            $pase = $this->pase($id);
            /** @var Resolucion|null $resolucion */
            $resolucion = $pase->resolucion;
            if (! $resolucion) {
                throw new \DomainException('La resolución fue eliminada.');
            }
            $circuito->enviar($resolucion, (int) $pase->oficina_destino_id, $pase->motivo, $pase->observacion, auth()->user());
        }, 'Reenviada: está de nuevo en camino.');
    }

    public function abrirNumerar(int $id): void
    {
        /** @var Resolucion|null $resolucion */
        $resolucion = $this->pase($id)->resolucion;
        $fecha = $resolucion?->fecha ? substr((string) $resolucion->fecha, 0, 10) : null;
        $this->numerandoId = $id;
        $this->numeroAsignado = Numeracion::siguiente(Numeracion::anioDe($fecha));
        $this->resetErrorBag();
    }

    public function cerrarNumerar(): void
    {
        $this->numerandoId = null;
    }

    /** Numeradora: asigna el número y la devuelve a la oficina que la creó. */
    public function numerar(CircuitoPases $circuito): void
    {
        if (! $this->numerandoId) {
            return;
        }

        $this->resetErrorBag();
        try {
            $circuito->numerarYDevolver($this->pase($this->numerandoId), $this->numeroAsignado, auth()->user());
        } catch (\DomainException $e) {
            $this->addError('numeroAsignado', $e->getMessage());

            return;
        }

        $this->numerandoId = null;
        $this->dispatch('bandeja-actualizada');
        $this->toast('success', 'Número asignado: la resolución volvió a la oficina que la creó.');
    }

    public function finalizar(int $id, CircuitoPases $circuito): void
    {
        $this->accion(fn () => $circuito->finalizar($this->pase($id), auth()->user()), 'Listo: salió de tus pendientes.');
    }

    private function accion(\Closure $hacer, string $ok): void
    {
        try {
            $hacer();
            $this->dispatch('bandeja-actualizada');
            $this->toast('success', $ok);
        } catch (\DomainException $e) {
            $this->toast('error', $e->getMessage(), 4000);
        }
    }

    /** Un pase que pasó por la oficina del usuario (de ida o de vuelta); el resto, 404. */
    private function pase(int $id): ResolucionPase
    {
        $oficinaId = $this->oficinaId();

        return ResolucionPase::query()
            ->where(fn ($q) => $q->where('oficina_destino_id', $oficinaId)->orWhere('oficina_origen_id', $oficinaId))
            ->findOrFail($id);
    }

    private function oficinaId(): int
    {
        $oficinaId = auth()->user()->oficinaIdPara('resolucion_ver');
        if ($oficinaId === null) {
            abort(403);
        }

        return $oficinaId;
    }

    public function render(): View
    {
        $oficinaId = $this->oficinaId();

        $consulta = match ($this->tab) {
            'pendientes' => ResolucionPase::query()->pendientesDe($oficinaId)->latest('fecha_recepcion'),
            'rechazadas' => ResolucionPase::query()->rechazadasDe($oficinaId)->latest('fecha_recepcion'),
            'enviados' => ResolucionPase::query()->enviadosPor($oficinaId)->latest('fecha_envio'),
            default => ResolucionPase::query()->entrantesDe($oficinaId)->latest('fecha_envio'),
        };

        $pases = $consulta->latest('id')
            ->with(['resolucion' => fn ($q) => $q->withTrashed(), 'oficinaOrigen', 'oficinaDestino', 'usuarioEnvia', 'usuarioRecibe', 'finalizadoPor'])
            ->paginate(15);

        return view('livewire.bandeja', [
            'pases' => $pases,
            'conteos' => [
                'entrantes' => ResolucionPase::query()->entrantesDe($oficinaId)->count(),
                'pendientes' => ResolucionPase::query()->pendientesDe($oficinaId)->count(),
                'rechazadas' => ResolucionPase::query()->rechazadasDe($oficinaId)->count(),
            ],
            // Recibir (aceptar, rechazar, finalizar) alcanza con ver; cancelar un pase enviado exige editar.
            'puedeRecibir' => CircuitoPases::oficinaReceptoraDe(auth()->user()) !== null,
            'puedeEnviar' => (bool) auth()->user()->permiso('resolucion_editar'),
            // Asignar número a las que llegan sin número: editar en una oficina que numera.
            'puedeNumerar' => (bool) auth()->user()->permiso('resolucion_editar') && Numeracion::puedeNumerar(auth()->user()),
        ]);
    }
}
