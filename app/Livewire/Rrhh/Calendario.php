<?php

namespace App\Livewire\Rrhh;

use App\Livewire\Rrhh\Concerns\ConAlcance;
use App\Services\Rrhh\Contracts\Calendario as CalendarioRrhh;
use App\Services\Rrhh\Hora;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Feriados y días no laborables del año (lo ve cualquier usuario). */
#[Title('Calendario')]
class Calendario extends Component
{
    use ConAlcance;

    #[Url]
    public int $anio = 0;

    public function mount(): void
    {
        if ($this->anio < 2000 || $this->anio > 2100) {
            $this->anio = Hora::hoy()->year;
        }
    }

    public function render(CalendarioRrhh $calendario): View
    {
        $feriados = $this->consultar(fn () => $calendario->feriados($this->anio), collect());
        $hoy = Hora::hoy()->startOfDay();
        $porMes = $feriados->groupBy(fn ($f) => $f->desde->month)->sortKeys();
        if ($this->anio === $hoy->year) {
            $porMes = $porMes->sortBy(fn ($_, int $mes) => [$mes < $hoy->month ? 1 : 0, $mes]);
        }

        return view('livewire.rrhh.calendario', [
            'porMes' => $porMes,
            'error' => $this->errorFuente,
            'hoy' => $hoy,
            // El próximo día no laborable (o el de hoy), para tenerlo a la vista sin recorrer los meses.
            'proximo' => $feriados->sortBy('desde')->first(fn ($f) => $f->hasta->gte($hoy)),
            // Lo cargado todo en mayúsculas ("A PARTIR DE 11:30HS") se muestra en oración; lo demás, como viene.
            'texto' => fn (?string $tipo) => match (true) {
                trim((string) $tipo) === '' => 'Feriado',
                Str::upper($tipo) === $tipo => Str::ucfirst(Str::lower(trim($tipo))),
                default => Str::ucfirst(trim($tipo)),
            },
        ]);
    }
}
