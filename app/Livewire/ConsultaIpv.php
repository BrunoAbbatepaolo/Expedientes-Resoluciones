<?php

namespace App\Livewire;

use App\Models\Oficina;
use App\Services\ExpedientesIpv;
use App\Traits\AuthorizesOficina;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pestaña "Expedientes IPV": consulta de solo lectura de todos los expedientes del
 * instituto (fuente: sistema viejo / mitivdb). Los pases oficiales se siguen haciendo allá.
 */
#[Lazy]
#[Title('Expedientes IPV')]
class ConsultaIpv extends Component
{
    use AuthorizesOficina;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $texto = '';

    #[Url(as: 'oficina', except: null)]
    public ?int $oficinaId = null;

    #[Url(except: '')]
    public string $desde = '';

    #[Url(except: '')]
    public string $hasta = '';

    /** "oficinas" cuando se llega desde el directorio de Oficinas: sin pestañas y con link para volver. */
    #[Url(except: '')]
    public string $origen = '';

    public function mount(): void
    {
        $this->autorizarPermiso('expediente_ver');
    }

    public function placeholder(): View
    {
        return view('livewire.consulta-ipv-placeholder', ['desdeOficinas' => request()->query('origen') === 'oficinas']);
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['texto', 'oficinaId', 'desde', 'hasta'], true)) {
            $this->resetPage();
        }
    }

    /** Atajos del panel de fecha. */
    public function rango(string $cual): void
    {
        $hoy = now();
        [$this->desde, $this->hasta] = match ($cual) {
            '30' => [$hoy->copy()->subDays(30)->toDateString(), $hoy->toDateString()],
            'anio' => [$hoy->copy()->startOfYear()->toDateString(), $hoy->toDateString()],
            default => [$hoy->copy()->startOfMonth()->toDateString(), $hoy->toDateString()],
        };
        $this->resetPage();
    }

    public function quitarFechas(): void
    {
        $this->reset(['desde', 'hasta']);
        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->reset(['texto', 'oficinaId', 'desde', 'hasta']);
        $this->resetPage();
    }

    public function render(ExpedientesIpv $ipv): View
    {
        $expedientes = null;
        $oficinas = collect();
        $error = false;

        try {
            $oficinas = $ipv->oficinas();
            $expedientes = $ipv->buscar([
                'texto' => $this->texto,
                'oficina_id' => $this->oficinaId,
                'desde' => $this->desde ?: null,
                'hasta' => $this->hasta ?: null,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $error = true;
        }

        $usuario = auth()->user();

        return view('livewire.consulta-ipv', compact('expedientes', 'oficinas', 'error') + [
            'desdeOficinas' => $this->origen === 'oficinas',
            // "Imprimir pases" (planilla de pases emitidos, como en mitiv): arranca en la oficina activa del usuario.
            'puedeImprimirPases' => (bool) $usuario?->puedeImprimirPases(),
            'origenPlanilla' => Oficina::whereKey($usuario?->oficinaAsignadaId())->value('mitiv_oficina_id'),
        ]);
    }
}
