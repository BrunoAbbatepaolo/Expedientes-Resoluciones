<?php

namespace App\Livewire\Personal;

use App\Livewire\Personal\Concerns\SoloPersonal;
use App\Models\PersonalAcceso;
use App\Models\PersonalEmpleado;
use App\Models\PersonalFamiliar;
use App\Models\PersonalNovedad;
use App\Services\Personal\CamposFicha;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Contexto;
use App\Services\Rrhh\Hora;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Ficha de un legajo del SCO (demp24bb, demp10, asig, empbaj11). Solo consulta. */
#[Title('Legajo de Personal')]
class FichaLegajo extends Component
{
    use SoloPersonal;

    #[Locked]
    public int $empleado;

    #[Url(except: 'datos')]
    public string $pestania = 'datos';

    /** Año de las novedades; null = el último con datos. */
    #[Url(except: null)]
    public ?int $anio = null;

    public function mount(int $empleado): void
    {
        $this->empleado = $empleado;
        $e = PersonalEmpleado::findOrFail($empleado);
        PersonalAcceso::create(['user_id' => auth()->id(), 'situacion' => $e->situacion, 'legajo' => $e->legajo]);
    }

    public function render(): View
    {
        $e = PersonalEmpleado::findOrFail($this->empleado);
        $c = new Contexto(Hora::hoy());
        $persona = ['situacion' => $e->situacion, 'legajo' => $e->legajo];

        $pestanias = CamposFicha::pestanias($e) + ['familia' => 'Familia', 'novedades' => 'Novedades'];
        if (! isset($pestanias[$this->pestania])) {
            $this->pestania = 'datos';
        }

        return view('livewire.personal.ficha-legajo', [
            'e' => $e,
            'pestanias' => $pestanias,
            'oficina' => $c->oficina($e->oficina),
            'otro' => PersonalEmpleado::where($persona)->whereKeyNot($e->id)->first(),
        ] + match ($this->pestania) {
            'familia' => ['tabla' => Columnas::tabla('familiares',
                ['parentesco', 'nombre', 'documento', 'nacimiento', 'edad', 'escolaridad', 'nivel', 'grado', 'ayuda_escolar', 'observaciones'],
                PersonalFamiliar::where($persona)->orderBy('codigo')->orderBy('fecha_nacimiento')->get(), $c)],
            'novedades' => $this->novedades($persona, $c),
            default => ['campos' => CamposFicha::de($e, $this->pestania, $c)],
        });
    }

    /**
     * @param  array{situacion: string, legajo: int}  $persona
     * @return array<string, mixed>
     */
    private function novedades(array $persona, Contexto $c): array
    {
        $anios = PersonalNovedad::where($persona)->distinct()->orderByDesc('anio')->pluck('anio')->all();
        $hasta = PersonalNovedad::ultimoPeriodo()[0] ?? null;
        if (! in_array($this->anio, $anios, true)) {
            // Hay cuotas cargadas a futuro: se abre en el último año que ya pasó.
            $this->anio = collect($anios)->first(fn (int $anio) => $anio <= $hasta) ?? $anios[0] ?? null;
        }

        return [
            'anios' => $anios,
            'tabla' => Columnas::tabla('novedades', ['periodo', 'codigo', 'descripcion', 'tipo', 'cantidad', 'monto', 'vencimiento', 'observaciones'],
                PersonalNovedad::where($persona)->where('anio', $this->anio)->orderByDesc('mes')->orderBy('codigo')->get(), $c),
        ];
    }
}
