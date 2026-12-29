<?php

namespace App\Livewire\Personal;

use App\Livewire\Personal\Concerns\SoloPersonal;
use App\Models\PersonalEmpleado;
use App\Services\Personal\Reportes\Contexto;
use App\Services\Personal\Reportes\Filtros;
use App\Services\Personal\Situaciones;
use App\Services\Rrhh\Hora;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Legajos del SCO, activos y pasivos (demp24bb, empbaj11). Solo consulta. */
#[Title('Legajos de Personal')]
class Legajos extends Component
{
    use SoloPersonal;
    use WithPagination;

    public const ESTADOS = ['activo' => 'Activos', 'pasivo' => 'Pasivos', 'todos' => 'Todos'];

    #[Url(as: 'q', except: '')]
    public string $texto = '';

    #[Url(except: '')]
    public string $situacion = '';

    #[Url(except: '')]
    public string $oficina = '';

    #[Url(except: 'activo')]
    public string $estado = 'activo';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->reset(['texto', 'situacion', 'oficina', 'estado']);
        $this->resetPage();
    }

    public function render(): View
    {
        if (! isset(self::ESTADOS[$this->estado])) {
            $this->estado = 'activo';
        }

        return view('livewire.personal.legajos', [
            'empleados' => PersonalEmpleado::buscar($this->texto)
                ->when($this->estado !== 'todos', fn ($q) => $q->where('estado', $this->estado))
                ->when($this->situacion !== '', fn ($q) => $q->where('situacion', $this->situacion))
                ->when($this->oficina !== '', fn ($q) => $q->where('oficina', (int) $this->oficina))
                ->orderBy('nombre')->orderBy('id')
                ->paginate(25),
            'contexto' => new Contexto(Hora::hoy()),
            'situaciones' => Situaciones::NOMBRES,
            'oficinas' => Filtros::oficinas(),
        ]);
    }
}
