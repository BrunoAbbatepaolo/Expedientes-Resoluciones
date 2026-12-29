<?php

namespace App\Livewire\Personal;

use App\Livewire\Personal\Concerns\SoloPersonal;
use App\Models\PersonalEmpleado;
use App\Models\PersonalNovedad;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Contexto;
use App\Services\Personal\Reportes\Filtros;
use App\Services\Personal\Situaciones;
use App\Services\Rrhh\Hora;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Retenciones y asignaciones de un mes (novret, novasi). Solo consulta. */
#[Title('Novedades de haberes')]
class Novedades extends Component
{
    use SoloPersonal;
    use WithPagination;

    #[Url(except: '')]
    public string $anio = '';

    /** Vacío = todo el año. */
    #[Url(except: '')]
    public string $mes = '';

    #[Url(except: '')]
    public string $tipo = '';

    #[Url(except: '')]
    public string $situacion = '';

    #[Url(except: '')]
    public string $codigo = '';

    #[Url(as: 'q', except: '')]
    public string $texto = '';

    public function mount(): void
    {
        if ($this->anio === '') {
            $this->irAlUltimo();
        }
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->reset(['tipo', 'situacion', 'codigo', 'texto']);
        $this->resetPage();
    }

    public function mover(int $meses): void
    {
        $this->corregirPeriodo();
        $mes = (int) $this->anio * 12 + max(1, (int) $this->mes) - 1 + ($meses <=> 0);
        [$this->anio, $this->mes] = [(string) intdiv($mes, 12), (string) ($mes % 12 + 1)];
        $this->resetPage();
    }

    public function render(): View
    {
        $this->corregirPeriodo();
        $c = new Contexto(Hora::hoy());
        $pagina = $this->consulta()->orderBy('mes')->orderBy('legajo')->orderBy('situacion')->orderBy('codigo')->paginate(50);

        return view('livewire.personal.novedades', [
            'pagina' => $pagina,
            'tabla' => Columnas::tabla('novedades', [...($this->mes === '' ? ['periodo'] : []), 'situacion', 'legajo', 'nombre', 'codigo', 'descripcion', 'tipo', 'cantidad', 'monto', 'vencimiento', 'observaciones'],
                $pagina->getCollection(), $c),
            'totales' => $this->totales($c),
            'meses' => Filtros::MESES,
            'tipos' => Filtros::TIPOS,
            'situaciones' => Situaciones::NOMBRES,
        ]);
    }

    /** @return Builder<PersonalNovedad> */
    private function consulta(): Builder
    {
        $texto = trim($this->texto);

        return PersonalNovedad::query()
            ->where('anio', (int) $this->anio)
            ->when($this->mes !== '', fn ($q) => $q->where('mes', (int) $this->mes))
            ->when($this->situacion !== '', fn ($q) => $q->where('situacion', $this->situacion))
            ->when(ctype_digit($this->codigo), fn ($q) => $q->where('codigo', (int) $this->codigo))
            ->when($this->tipo !== '', fn ($q) => $q->whereIn('codigo', fn ($s) => $s->select('codigo')->from('personal_codigos')->where('tipo', $this->tipo)))
            // Un número es el legajo: hay historial de personas que ya no están en la tabla.
            ->when($texto !== '', fn ($q) => ctype_digit($texto)
                ? $q->where('legajo', (int) $texto)
                : $q->whereExists(PersonalEmpleado::buscar($texto)->selectRaw('1')
                    ->whereColumn('personal_empleados.situacion', 'personal_novedades.situacion')
                    ->whereColumn('personal_empleados.legajo', 'personal_novedades.legajo')->toBase()));
    }

    /** @return array<string, array{int, float}> tipo (R, A o vacío si el código no está en la tabla) => [cantidad, importe] */
    private function totales(Contexto $c): array
    {
        $totales = ['R' => [0, 0.0], 'A' => [0, 0.0], '' => [0, 0.0]];
        foreach ($this->consulta()->groupBy('codigo')->toBase()->get(['codigo', DB::raw('count(*) as cantidad'), DB::raw('sum(monto) as importe')]) as $codigo) {
            $tipo = $c->tipo($codigo->codigo);
            $totales[$tipo] = [$totales[$tipo][0] + $codigo->cantidad, round($totales[$tipo][1] + (float) $codigo->importe, 2)];
        }

        return array_filter($totales, fn (array $t) => $t[0] > 0);
    }

    private function corregirPeriodo(): void
    {
        if (! ctype_digit($this->anio) || strlen($this->anio) > 4) {
            $this->irAlUltimo();
        }
        if ($this->mes !== '' && ! isset(Filtros::MESES[$this->mes])) {
            $this->mes = '';
        }
    }

    private function irAlUltimo(): void
    {
        [$anio, $mes] = PersonalNovedad::ultimoPeriodo() ?? [Hora::hoy()->year, Hora::hoy()->month];
        [$this->anio, $this->mes] = [(string) $anio, (string) $mes];
    }
}
