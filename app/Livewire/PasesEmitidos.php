<?php

namespace App\Livewire;

use App\Models\Oficina;
use App\Services\ExpedientesIpv;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Informe "Pases emitidos": expedientes que salieron de una oficina (o de todas) en un período, con
 * origen, destino y quién hizo el pase. Fuente: mitivdb (solo lectura). Se puede imprimir o bajar en CSV.
 */
#[Title('Pases emitidos')]
class PasesEmitidos extends Component
{
    use WithPagination;

    #[Url(as: 'origen', except: null)]
    public ?int $origenId = null;

    #[Url(except: '')]
    public string $desde = '';

    #[Url(except: '')]
    public string $hasta = '';

    public bool $porDestino = false;

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->puedeImprimirPases(), 403);

        // Sin filtros en la URL abre como la planilla del día: hoy y la oficina activa del usuario.
        if ($this->desde === '' && $this->hasta === '') {
            $this->desde = $this->hasta = now()->toDateString();
            $this->origenId ??= Oficina::whereKey(auth()->user()->oficinaAsignadaId())->value('mitiv_oficina_id');
        }
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['origenId', 'desde', 'hasta'], true)) {
            $this->resetPage();
        }
    }

    public function render(ExpedientesIpv $ipv): View
    {
        abort_unless((bool) auth()->user()?->puedeImprimirPases(), 403);

        $oficinas = collect();
        $filas = null;
        $truncado = false;
        $error = false;
        $aviso = ExpedientesIpv::errorDePeriodo($this->desde, $this->hasta);

        try {
            $oficinas = $ipv->oficinas();

            if ($aviso === null) {
                ['filas' => $todas, 'truncado' => $truncado] = $ipv->pasesEmitidos($this->origenId, $this->desde, $this->hasta);
                $pagina = $this->getPage();
                $filas = new LengthAwarePaginator($todas->forPage($pagina, 25)->values(), $todas->count(), 25, $pagina, ['path' => request()->url()]);
            }
        } catch (\Throwable $e) {
            report($e);
            $error = true;
        }

        return view('livewire.pases-emitidos', compact('oficinas', 'filas', 'truncado', 'aviso', 'error'));
    }
}
