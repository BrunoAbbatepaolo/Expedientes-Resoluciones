<?php

namespace App\Livewire\Personal;

use App\Enums\ModoPersonal;
use App\Livewire\Rrhh\Concerns\ConAlcance;
use App\Services\Personal\Diferencia;
use App\Services\Personal\Diferencias as ServicioDiferencias;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

/** Legajos que no coinciden entre el SCO y mitiv, para que Personal los revise. No cambia datos de ninguno. */
#[Title('Diferencias SCO / mitiv')]
class Diferencias extends Component
{
    use ConAlcance;
    use WithPagination;

    private const POR_PAGINA = 25;

    #[Url(except: 'ingreso')]
    public string $campo = 'ingreso';

    #[Url(except: 'pendientes')]
    public string $estado = 'pendientes';

    #[Url(as: 'q', except: '')]
    public string $texto = '';

    /** Diferencia con la nota abierta. */
    public ?string $revisando = null;

    public string $nota = '';

    /** En cada pedido, no solo al entrar: pueden apagar el módulo o quitar el permiso con la pantalla abierta. */
    public function boot(): void
    {
        abort_unless(ModoPersonal::actual()->visible(), 404);
        $this->exigir((bool) auth()->user()?->permiso('personal_ver'));
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['campo', 'estado', 'texto'], true)) {
            $this->resetPage();
            $this->cerrarNota();
        }
    }

    public function abrirNota(string $clave): void
    {
        $this->cerrarNota();
        $this->revisando = $clave;
    }

    public function cerrarNota(): void
    {
        $this->reset(['revisando', 'nota']);
        $this->resetValidation();
    }

    public function revisar(string $clave, string $huella, ServicioDiferencias $diferencias): void
    {
        $this->exigir(auth()->user()->permiso('personal_editar'));
        $this->validate(['nota' => 'nullable|string|max:255'], ['nota.max' => 'La nota puede tener hasta 255 caracteres.']);

        try {
            $listo = $this->consultar(function () use ($diferencias, $clave, $huella) {
                try {
                    $diferencias->revisar($clave, auth()->user(), $this->nota, $huella);
                } catch (QueryException $e) {
                    // El mensaje original trae los datos personales y la nota: no van al log.
                    throw new RuntimeException("Falló la base de datos al revisar una diferencia (error {$e->getCode()}).");
                }

                return true;
            }, false);
            $mensaje = $listo ? 'Marcada como revisada.' : 'No se pudo guardar. Probá de nuevo en unos minutos.';
        } catch (ModelNotFoundException) {
            $listo = false;
            $mensaje = 'Los datos cambiaron: revisala de nuevo.';
        }

        $this->cerrarNota();
        $this->dispatch('toast', type: $listo ? 'success' : 'error', message: $mensaje);
    }

    public function deshacer(string $clave, ServicioDiferencias $diferencias): void
    {
        $this->exigir(auth()->user()->permiso('personal_editar'));
        $diferencias->deshacer($clave);
        $this->dispatch('toast', type: 'success', message: 'Volvió a pendientes.');
    }

    public function render(ServicioDiferencias $servicio): View
    {
        if (! isset(ServicioDiferencias::CAMPOS[$this->campo])) {
            $this->campo = 'ingreso';
        }
        if (! in_array($this->estado, ['pendientes', 'revisadas'], true)) {
            $this->estado = 'pendientes';
        }

        $datos = $this->consultar(function () use ($servicio) {
            $todas = $servicio->todas();
            $buscado = self::normalizar($this->texto);
            $lista = $todas->filter(fn (Diferencia $d) => $d->campo === $this->campo
                && ($d->revision !== null) === ($this->estado === 'revisadas')
                && ($buscado === '' || str_contains(self::normalizar("{$d->nombre} {$d->situacion}-{$d->legajo}"), $buscado)));
            $pagina = min(max(1, $this->getPage()), max(1, (int) ceil($lista->count() / self::POR_PAGINA)));

            return [
                'diferencias' => new LengthAwarePaginator($lista->forPage($pagina, self::POR_PAGINA)->values(), $lista->count(), self::POR_PAGINA, $pagina, ['path' => route('personal.diferencias')]),
                'resumen' => $servicio->resumen($todas),
            ];
        }, ['diferencias' => null, 'resumen' => []]);

        return view('livewire.personal.diferencias', $datos + [
            'campos' => ServicioDiferencias::CAMPOS,
            'error' => $this->errorFuente,
            'puedeEditar' => auth()->user()->permiso('personal_editar'),
        ]);
    }

    private static function normalizar(string $texto): string
    {
        return trim(Str::lower(Str::ascii($texto)));
    }
}
