<?php

namespace App\Livewire;

use App\Livewire\Forms\ResolucionForm;
use App\Models\Oficina;
use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Services\Resoluciones\CircuitoPases;
use App\Services\Resoluciones\Numeracion;
use App\Services\Resoluciones\Tipos;
use App\Traits\AuthorizesOficina;
use App\Traits\NotificaUi;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Resoluciones extends Component
{
    use AuthorizesOficina;
    use NotificaUi;
    use WithFileUploads;
    use WithPagination;

    private const POR_PAGINA = 20;

    public ResolucionForm $resolucionForm;

    /** Búsqueda por número de expediente, de resolución o barrio/casa. */
    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    /** Filtro por tipo (Tipos::TODOS) o 'otras' (las cargadas sin tipo). */
    #[Url(except: '')]
    public string $tipo = '';

    /** Resolución cuyo historial se está mostrando. */
    #[Locked]
    public ?int $historialId = null;

    // Propiedad para saber qué registro eliminar
    #[Locked]
    public $resolucionIdParaBorrar;

    /** Resolución que se está enviando a otra oficina (modal "Enviar"). */
    #[Locked]
    public ?int $envioId = null;

    public ?int $envioDestino = null;

    /** Sin número (y no es nota): solo puede ir a una oficina que numera. */
    #[Locked]
    public bool $envioSinNumero = false;

    public string $envioMotivo = 'cumplimiento';

    public string $envioObservacion = '';

    /**
     * Prepara el modal de Edición cargando los datos
     */
    public function cargarResolucion($id)
    {
        $this->resetValidation();
        $resolucion = Resolucion::findOrFail($id);
        $this->autorizarResolucion($resolucion, 'resolucion_editar');

        // Pasamos la data al Form Object
        $this->resolucionForm->loadResolucion($resolucion);
        unset($this->numeroSugeridoEdicion);
    }

    /** Sugiere el siguiente número del año cuando la oficina numera y la edición no es una nota. */
    #[Computed]
    public function numeroSugeridoEdicion(): ?string
    {
        if (! isset($this->resolucionForm->resolucion)) {
            return null;
        }

        $res = $this->resolucionForm->resolucion;
        if (Tipos::esNota($res->tipo) || ! Numeracion::puedeNumerar(auth()->user())) {
            return null;
        }

        $fecha = $this->resolucionForm->fecha ?: ($res->fecha ? substr((string) $res->fecha, 0, 10) : null);

        return Numeracion::siguiente(Numeracion::anioDe($fecha));
    }

    public function usarNumeroSugerido(): void
    {
        $numero = $this->numeroSugeridoEdicion();
        if ($numero !== null) {
            $this->resolucionForm->numero_resolucion = $numero;
        }
    }

    /**
     * Guarda los cambios de la EDICIÓN
     */
    public function guardarEdicion()
    {
        $this->autorizarResolucion($this->resolucionForm->resolucion, 'resolucion_editar');

        try {
            $this->resolucionForm->update();
        } catch (\DomainException $e) {
            $this->toast('error', $e->getMessage(), 4500);

            return;
        }

        // Cerramos el modal de edición
        $this->cerrarModal('edit-profile');
        $this->toast('success', 'Resolución modificada con éxito');
    }

    /**
     * Almacena temporalmente el ID de la resolución que se quiere borrar
     */
    public function confirmarBorrado($id)
    {
        $this->autorizarPermiso('resolucion_eliminar');
        $this->resolucionIdParaBorrar = $id;
    }

    /**
     * Ejecuta la eliminación definitiva
     */
    public function borrar()
    {
        if ($this->resolucionIdParaBorrar) {
            $resolucion = Resolucion::findOrFail($this->resolucionIdParaBorrar);
            $this->autorizarResolucion($resolucion, 'resolucion_eliminar');

            // Si otra oficina la tiene (en camino o en sus pendientes), borrarla le dejaría un pase sin resolución.
            if ($resolucion->paseActivo()) {
                $this->cerrarModal('delete-profile');
                $this->toast('error', 'Está enviada a otra oficina: cancelá el pase (o esperá a que la rechacen) antes de eliminarla.', 4500);

                return;
            }

            $resolucion->delete();
            $this->resolucionIdParaBorrar = null;

            $this->cerrarModal('delete-profile');
            $this->toast('success', 'Resolución eliminada');
        }
    }

    public function abrirEnvio(int $id): void
    {
        $resolucion = Resolucion::findOrFail($id);
        $this->autorizarResolucion($resolucion, 'resolucion_editar');

        $this->envioId = $id;
        $this->envioSinNumero = ! $resolucion->numero_resolucion && ! Tipos::esNota($resolucion->tipo);
        unset($this->oficinasDestino);
        $numeradoras = Oficina::numeradorasDeResoluciones();
        $this->envioDestino = $this->envioSinNumero && count($numeradoras) === 1 ? $numeradoras[0] : null;
        $this->envioMotivo = 'cumplimiento';
        $this->envioObservacion = '';
        $this->resetErrorBag();
    }

    public function cerrarEnvio(): void
    {
        $this->envioId = null;
    }

    public function enviar(CircuitoPases $circuito): void
    {
        if (! $this->envioId) {
            return;
        }

        $resolucion = Resolucion::findOrFail($this->envioId);
        $this->autorizarResolucion($resolucion, 'resolucion_editar');
        $this->resetErrorBag();

        if (! $this->envioDestino) {
            $this->addError('envioDestino', 'Elegí la oficina de destino.');

            return;
        }

        try {
            $pase = $circuito->enviar($resolucion, (int) $this->envioDestino, $this->envioMotivo, $this->envioObservacion, auth()->user());
        } catch (\DomainException $e) {
            $this->addError('envioDestino', $e->getMessage());

            return;
        }

        $this->envioId = null;
        $this->toast('success', 'Enviada a '.($pase->oficinaDestino->nombre ?? 'la oficina').'. Queda la constancia en Bandeja → Enviados.', 3500);
    }

    /** La oficina dueña ya puso el número en el texto (p. ej. una resolución vieja que no se corrige desde SiRex). */
    public function quitarAvisoNumero(int $id): void
    {
        $resolucion = Resolucion::findOrFail($id);
        $this->autorizarResolucion($resolucion, 'resolucion_editar');
        $resolucion->forceFill(['numero_falta_en_texto_at' => null])->save();
        $this->toast('success', 'Listo: se quitó el aviso.');
    }

    /** La copia que queda en el expediente: se marca (o desmarca) a mano. */
    public function marcarCopiaExpediente(int $id, bool $agregada, CircuitoPases $circuito): void
    {
        $resolucion = Resolucion::findOrFail($id);
        $this->autorizarResolucion($resolucion, 'resolucion_editar');

        try {
            $circuito->marcarCopiaExpediente($resolucion, $agregada, auth()->user());
            $this->toast('success', $agregada ? 'Marcada: la copia está agregada al expediente.' : 'Se quitó la marca de la copia del expediente.');
        } catch (\DomainException $e) {
            $this->toast('error', $e->getMessage(), 4000);
        }
    }

    /** Oficinas a las que se puede enviar (todas menos la propia; sin número, solo las que numeran). */
    #[Computed]
    public function oficinasDestino(): array
    {
        $propia = auth()->user()?->oficinaIdPara('resolucion_editar');

        return Oficina::query()->when($propia, fn ($q) => $q->whereKeyNot($propia))
            ->when($this->envioSinNumero, fn ($q) => $q->whereKey(Oficina::numeradorasDeResoluciones()))
            ->orderBy('nombre')->pluck('nombre', 'id')->all();
    }

    public function limpiarFiltros(): void
    {
        $this->reset('buscar', 'tipo');
        $this->resetPage();
    }

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingTipo(): void
    {
        $this->resetPage();
    }

    /**
     * Quién creó y modificó la resolución (tabla de auditoría), del más nuevo al más viejo.
     *
     * @return list<array{cuando: string, quien: string, que: string, cambios: list<string>}>
     */
    #[Computed]
    public function historial(): array
    {
        if (! $this->historialId) {
            return [];
        }

        $resolucion = Resolucion::findOrFail($this->historialId);
        $this->autorizarResolucion($resolucion, 'resolucion_ver');

        $etiquetas = [
            'numero_exp' => 'Expediente', 'numero_resolucion' => 'N° de resolución', 'fecha' => 'Fecha',
            'cod_barrio' => 'Barrio', 'cod_casa' => 'Casa', 'fecha_ingreso' => 'Fecha de ingreso', 'tipo' => 'Tipo',
        ];

        return $resolucion->audits()->with('user')->latest('id')->limit(50)->get()->map(function ($a) use ($etiquetas) {
            $cambios = [];
            foreach ((array) $a->new_values as $campo => $nuevo) {
                if (! isset($etiquetas[$campo]) || $a->event === 'created') {
                    continue;
                }
                $antes = $a->old_values[$campo] ?? null;
                $cambios[] = $etiquetas[$campo].': '.($antes !== null && $antes !== '' ? $antes : '(vacío)').' → '.($nuevo !== null && $nuevo !== '' ? $nuevo : '(vacío)');
            }

            return [
                'cuando' => $a->created_at?->format('d/m/Y H:i') ?? '',
                'quien' => $a->user->name ?? 'Sistema',
                'que' => match ($a->event) {
                    'created' => 'Creó la resolución',
                    'deleted' => 'Eliminó la resolución',
                    default => 'Modificó la resolución',
                },
                'cambios' => $cambios,
            ];
        })->all();
    }

    /**
     * Versiones anteriores (cómo estaba antes de cada modificación), de la más nueva a la más vieja.
     *
     * @return list<array{numero: int, cuando: string, quien: string, motivo: ?string, url: string}>
     */
    #[Computed]
    public function versiones(): array
    {
        if (! $this->historialId) {
            return [];
        }

        $resolucion = Resolucion::findOrFail($this->historialId);
        $this->autorizarResolucion($resolucion, 'resolucion_ver');

        return $resolucion->versiones()->with(['user', 'rechazo'])->latest('version')->limit(50)->get()->map(fn ($v) => [
            'numero' => $v->version,
            'cuando' => $v->created_at?->format('d/m/Y H:i') ?? '',
            'quien' => $v->user->name ?? 'Sistema',
            'motivo' => $v->rechazo?->observacion_recepcion,
            'url' => route('resoluciones.version', [$resolucion, $v]),
        ])->all();
    }

    public function verHistorial(int $id): void
    {
        $resolucion = Resolucion::findOrFail($id);
        $this->autorizarResolucion($resolucion, 'resolucion_ver');
        $this->historialId = $id;
        unset($this->historial, $this->versiones);
    }

    public function render()
    {
        // Sin permiso no se consulta nada (la vista ya muestra el aviso).
        if (! auth()->user()?->permiso('resolucion_ver')) {
            return view('livewire.resoluciones', [
                'resolucionesConExpediente' => new LengthAwarePaginator([], 0, self::POR_PAGINA),
                'tiposPresentes' => collect(),
                'total' => 0,
                'miOficina' => null,
                'circuito' => false,
                'puedeNumerar' => false,
                'motivos' => [],
            ]);
        }

        $visibles = Resolucion::query()->visiblesPara(auth()->user());

        // Tipos presentes (para los filtros) y total, antes de aplicar la búsqueda.
        $tiposPresentes = (clone $visibles)->select('tipo')->distinct()->pluck('tipo')
            ->map(fn ($t) => $t ?: 'otras')->unique()->sort()->values();
        $total = (clone $visibles)->count();

        $tipo = $this->tipo === 'otras' || in_array($this->tipo, Tipos::TODOS, true) ? $this->tipo : '';
        $resoluciones = $visibles->filtrar($this->buscar, $tipo)->with(['archivos', 'ultimoPase.oficinaDestino'])->latest()->paginate(self::POR_PAGINA);

        // 'expediente' viene de pgsql_mitiv (otro servidor): si no responde, se
        // muestra el listado igual, sin el número de expediente.
        try {
            $resoluciones->getCollection()->load('expediente');
        } catch (\Throwable $e) {
            report($e);
            $resoluciones->getCollection()->each->setRelation('expediente', null);
        }

        return view('livewire.resoluciones', [
            'resolucionesConExpediente' => $resoluciones,
            'tiposPresentes' => $tiposPresentes,
            'total' => $total,
            'miOficina' => auth()->user()->oficinaIdPara('resolucion_editar'),
            'circuito' => (bool) config('sirex.pases_resoluciones'),
            'puedeNumerar' => Numeracion::puedeNumerar(auth()->user()),
            'motivos' => ResolucionPase::MOTIVOS,
        ]);
    }
}
