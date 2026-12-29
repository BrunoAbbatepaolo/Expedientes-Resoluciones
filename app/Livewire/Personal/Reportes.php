<?php

namespace App\Livewire\Personal;

use App\Livewire\Personal\Concerns\SoloPersonal;
use App\Models\PersonalNovedad;
use App\Services\Personal\Reportes\Catalogo;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Filtros;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Elegir un reporte y sus opciones; se abre en una hoja para imprimir o se baja en CSV (ReporteController). */
#[Title('Reportes de Personal')]
class Reportes extends Component
{
    use SoloPersonal;

    #[Url(as: 'r', except: '')]
    public string $clave = '';

    /** @var array<string, string> */
    public array $filtros = [];

    public string $orden = '';

    public string $agrupar = '';

    /** @var list<string> */
    public array $columnas = [];

    public function mount(): void
    {
        if ($this->clave !== '') {
            $this->elegir($this->clave);
        }
    }

    public function elegir(string $clave): void
    {
        $reporte = Catalogo::buscar($clave);
        $this->reset(['filtros', 'orden', 'agrupar', 'columnas']);
        $this->clave = $reporte === null ? '' : $clave;
        if ($reporte === null) {
            return;
        }

        $this->orden = array_key_first($reporte->ordenes);
        $this->columnas = $reporte->columnas;
        if ($reporte->fuente === 'novedades' && $periodo = PersonalNovedad::ultimoPeriodo()) {
            $this->filtros = ['anio' => (string) $periodo[0], 'mes' => (string) $periodo[1]];
        }
    }

    public function render(): View
    {
        $reporte = Catalogo::buscar($this->clave);
        $error = $url = null;
        if ($reporte !== null) {
            try {
                $filtros = Filtros::validar($reporte, $this->filtros);
                $disponibles = array_keys(Columnas::para($reporte->fuente));
                // En el orden en que las define el reporte, no en el que se tildaron.
                $orden = array_unique([...$reporte->columnas, ...$disponibles]);
                $url = route('personal.reportes.ver', ['reporte' => $reporte->clave] + $filtros + array_filter([
                    'orden' => $this->orden,
                    'agrupar' => $this->agrupar,
                    'columnas' => implode(',', array_intersect($orden, $this->columnas)),
                ]));
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        return view('livewire.personal.reportes', [
            'catalogo' => collect(Catalogo::todos())->groupBy('categoria'),
            'reporte' => $reporte,
            'disponibles' => $reporte ? array_map(fn (array $c) => $c[0], Columnas::para($reporte->fuente)) : [],
            'url' => $url,
            'error' => $error,
            'puedeCsv' => (bool) auth()->user()->permiso('exportar_listados'),
        ]);
    }
}
