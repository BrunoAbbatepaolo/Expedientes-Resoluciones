<?php

namespace App\Services\Rrhh\Mitiv;

use App\Enums\NivelDatoRrhh;
use App\Models\Mitiv\Categoria;
use App\Models\Mitiv\Empleado;
use App\Models\Mitiv\EmpleadoArchivo;
use App\Models\Mitiv\EmpleadoMovimiento;
use App\Models\Mitiv\Familiar;
use App\Models\Mitiv\FojaServicio;
use App\Models\Mitiv\Parentesco;
use App\Models\Mitiv\SituacionLaboral;
use App\Models\RrhhAcceso;
use App\Services\Personal\CategoriasSco;
use App\Services\Personal\DatosSco;
use App\Services\Rrhh\Alcance;
use App\Services\Rrhh\Contracts\Legajos;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class LegajosMitiv implements Legajos
{
    use ConsultaMitiv;

    private const RELACIONES = ['oficinaRrhh:id,nombre', 'situacionLaboral:id,nombre', 'categoriaTitular:id,nombre', 'categoriaInterina:id,nombre'];

    public function __construct(private readonly CategoriasSco $categoriasSco, private readonly DatosSco $datosSco) {}

    public function propio(Alcance $alcance): ?Empleado
    {
        if ($alcance->empleadoId === null) {
            return null;
        }

        $empleado = Empleado::conNivel(NivelDatoRrhh::Sensible)->with(self::RELACIONES)->find($alcance->empleadoId);
        $this->ponerCategoriasSco($empleado === null ? [] : [$empleado]);

        return $empleado;
    }

    public function buscar(Alcance $alcance, array $filtros, int $porPagina = 20): LengthAwarePaginator
    {
        if (! $alcance->rrhh && ! $alcance->esJefe()) {
            throw new AuthorizationException('Necesitás el permiso de RRHH o ser jefe.');
        }

        $query = $this->visibles($alcance)
            ->conNivel(NivelDatoRrhh::Basico)
            ->with(['oficinaRrhh:id,nombre', 'situacionLaboral:id,nombre', 'categoriaTitular:id,nombre']);

        match ($filtros['estado'] ?? 'activos') {
            'pasivos' => $query->pasivos(),
            'todos' => null,
            default => $query->activos(),
        };

        $texto = trim((string) ($filtros['texto'] ?? ''));
        if ($texto !== '') {
            $this->filtrarTexto($query, $texto, $alcance->rrhh);
        }

        foreach (['oficina_id' => 'oficina_id', 'situacion_laboral_id' => 'situacion_laboral_id'] as $filtro => $columna) {
            if (! empty($filtros[$filtro])) {
                $query->where('empleados.'.$columna, (int) $filtros[$filtro]);
            }
        }

        if (isset($filtros['categoria_id'])) {
            $this->filtrarCategoria($query, (int) $filtros['categoria_id']);
        }

        $pagina = $query->orderBy('empleados.apellido')->orderBy('empleados.nombre')->paginate($porPagina);
        $this->ponerCategoriasSco($pagina->items());

        return $pagina;
    }

    public function ficha(Alcance $alcance, int $empleadoId, bool $registrarAcceso = true): array
    {
        $nivel = $this->nivelDe($alcance, $empleadoId);
        $propio = $empleadoId === $alcance->empleadoId;
        $personal = $nivel->incluye(NivelDatoRrhh::Personal);

        $empleado = Empleado::conNivel($nivel)->with(self::RELACIONES)->findOrFail($empleadoId);
        $this->ponerCategoriasSco([$empleado]);

        $familia = collect();
        if ($personal) {
            $parentescos = Parentesco::pluck('nombre', 'id');
            $familia = Familiar::where('empleado_id', $empleadoId)
                ->where(fn ($q) => $q->where('habilitado', true)->orWhereNull('habilitado'))
                ->get($nivel->columnasFamiliar())
                ->each(fn (Familiar $f) => $f->setAttribute('parentesco', $parentescos[$f->parentesco_id] ?? null));
        }

        if ($registrarAcceso && ! $propio && $personal) {
            RrhhAcceso::create(['user_id' => $alcance->userId, 'empleado_id' => $empleadoId, 'nivel' => $nivel->etiqueta()]);
        }

        return [
            'empleado' => $empleado,
            'nivel' => $nivel,
            'propio' => $propio,
            'familia' => $familia,
            'fojas' => $personal
                ? FojaServicio::where('empleado_id', $empleadoId)->orderByDesc('fecha')->get(['id', 'fecha', 'resolucion_decreto', 'nro_res_dec', 'observacion'])
                : collect(),
            'movimientos' => $personal
                ? EmpleadoMovimiento::where('empleado_id', $empleadoId)->orderByDesc('fecha')->get(['id', 'fecha', 'resolucion', 'motivo', 'tipo'])
                : collect(),
            'archivos' => $personal
                ? EmpleadoArchivo::where('empleado_id', $empleadoId)->where('habilitado', true)->orderByDesc('created_at')->get()
                : collect(),
        ];
    }

    public function archivo(Alcance $alcance, int $empleadoId, int $archivoId): ?object
    {
        if (! $this->nivelDe($alcance, $empleadoId)->incluye(NivelDatoRrhh::Personal)) {
            throw new AuthorizationException('No tenés acceso a los archivos de este legajo.');
        }

        return EmpleadoArchivo::withoutGlobalScope('sin_contenido')
            ->where('empleado_id', $empleadoId)
            ->where('habilitado', true)
            ->find($archivoId, ['id', 'nombre', 'mimetype', 'contenido']);
    }

    public function equipo(Alcance $alcance, ?int $oficinaId = null): Collection
    {
        if ($oficinaId !== null && ! $alcance->veOficina($oficinaId)) {
            throw new AuthorizationException('No tenés acceso a esa oficina.');
        }

        $query = $oficinaId !== null ? Empleado::query()->where('empleados.oficina_id', $oficinaId) : $this->visibles($alcance);

        return $query->conNivel(NivelDatoRrhh::Basico)
            ->activos()
            ->with('oficinaRrhh:id,nombre')
            ->orderBy('empleados.apellido')
            ->orderBy('empleados.nombre')
            ->get();
    }

    public function buscarRapido(Alcance $alcance, string $texto, int $limite = 5): Collection
    {
        $texto = trim($texto);
        if ((! $alcance->rrhh && ! $alcance->esJefe()) || mb_strlen($texto) < 3) {
            return collect();
        }

        $query = $this->visibles($alcance)->conNivel(NivelDatoRrhh::Basico)->activos()->with('oficinaRrhh:id,nombre');
        $this->filtrarTexto($query, $texto, false);

        return $query->orderBy('empleados.apellido')->limit($limite)->get();
    }

    public function cumpleanios(Alcance $alcance, int $mes): Collection
    {
        $this->soloRrhh($alcance);

        return Empleado::query()->conNivel(NivelDatoRrhh::Basico)->addSelect('empleados.fecha_nacimiento')
            ->activos()
            ->with('oficinaRrhh:id,nombre')
            ->get()
            ->filter(fn (Empleado $e) => $e->fecha_nacimiento?->month === $mes) // no en la consulta: la fecha que vale es la del SCO
            ->map(fn (Empleado $e) => self::fila([
                // Solo día y mes: la fecha de nacimiento completa es un dato personal que este informe no muestra.
                'dia' => $e->fecha_nacimiento->day,
                'legajo' => $e->legajo,
                'apellido' => $e->apellido,
                'nombre' => $e->nombre,
                'oficina' => $e->oficinaRrhh->nombre ?? '',
            ]))
            ->sortBy([['dia', 'asc'], ['apellido', 'asc'], ['nombre', 'asc']])
            ->values();
    }

    public function antiguedad(Alcance $alcance, CarbonImmutable $al, ?int $situacionId = null): Collection
    {
        $this->soloRrhh($alcance);

        $ambitos = ['nacional', 'provincial', 'municipal'];
        $columnas = [];
        foreach ($ambitos as $ambito) {
            foreach (['anio', 'mes', 'dia'] as $parte) {
                $columnas[] = "empleados.{$parte}_reconocimiento_{$ambito}";
            }
        }

        return Empleado::query()->conNivel(NivelDatoRrhh::Basico)->addSelect($columnas)
            ->activos()
            ->when($situacionId, fn ($q) => $q->where('empleados.situacion_laboral_id', $situacionId))
            ->with('situacionLaboral:id,nombre')
            ->get()
            // No en la consulta: la fecha que vale es la del SCO.
            ->filter(fn (Empleado $e) => $e->fecha_ingreso !== null && $e->fecha_ingreso->toDateString() <= $al->toDateString())
            ->sortBy([['fecha_ingreso', 'asc'], ['apellido', 'asc']])
            ->map(function (Empleado $e) use ($al, $ambitos) {
                $dif = $e->fecha_ingreso->diff($al);
                $meses = $dif->y * 12 + $dif->m;
                $dias = $dif->d;
                $reconocidos = [0, 0, 0];
                foreach ($ambitos as $ambito) {
                    $reconocidos[0] += (int) $e->{"anio_reconocimiento_{$ambito}"};
                    $reconocidos[1] += (int) $e->{"mes_reconocimiento_{$ambito}"};
                    $reconocidos[2] += (int) $e->{"dia_reconocimiento_{$ambito}"};
                }
                $totalMeses = $meses + $reconocidos[0] * 12 + $reconocidos[1] + intdiv($dias + $reconocidos[2], 30);
                $totalDias = ($dias + $reconocidos[2]) % 30;

                return self::fila([
                    'legajo' => $e->legajo,
                    'apellido' => $e->apellido,
                    'nombre' => $e->nombre,
                    'situacion' => $e->situacionLaboral->nombre ?? '',
                    'ingreso' => $e->fecha_ingreso,
                    'antiguedad_ipv' => intdiv($meses, 12).' años, '.($meses % 12).' meses, '.$dias.' días',
                    'antiguedad_total' => intdiv($totalMeses, 12).' años, '.($totalMeses % 12).' meses, '.$totalDias.' días',
                ]);
            })
            ->values();
    }

    public function situaciones(): Collection
    {
        return Cache::remember('rrhh.situaciones', now()->addHour(), fn () => SituacionLaboral::orderBy('nombre')->pluck('nombre', 'id'));
    }

    public function categorias(): Collection
    {
        // Por número y no por id de mitiv: el SCO tiene categorías que mitiv no.
        $enMitiv = Cache::remember('rrhh.categorias.numeros', now()->addHour(), fn () => Categoria::pluck('nombre'));

        return $enMitiv->concat($this->categoriasSco->enUso())
            ->mapWithKeys(fn (string|int $numero) => [(int) $numero => (string) $numero])
            ->sortKeys();
    }

    /**
     * Cambia las categorías leídas de mitiv por las del SCO, que son las que valen.
     *
     * @param  array<int, Empleado>  $empleados
     */
    private function ponerCategoriasSco(array $empleados): void
    {
        if ($empleados === []) {
            return;
        }

        $categoria = fn (?int $numero) => $numero ? (new Categoria)->forceFill(['nombre' => (string) $numero]) : null;
        $sco = $this->categoriasSco->porEmpleado(array_map(fn (Empleado $e) => $e->id, $empleados));
        foreach ($empleados as $empleado) {
            if ($propias = $sco->get($empleado->id)) {
                $empleado->setRelation('categoriaTitular', $categoria($propias->categoria));
                $empleado->setRelation('categoriaInterina', $categoria($propias->categoria_interina));
            }
        }
    }

    /** Por la categoría que se muestra: la del SCO, o la de mitiv para quien no la tiene en el SCO. */
    private function filtrarCategoria(Builder $query, int $numero): void
    {
        $sco = $this->categoriasSco->porEmpleado();
        $enMitiv = Categoria::where('nombre', (string) $numero)->pluck('id');

        $query->where(fn ($q) => $q
            ->whereIn('empleados.id', $sco->where('categoria', $numero)->keys())
            ->orWhere(fn ($q) => $q->whereIn('empleados.categoria_titular_id', $enMitiv)->whereNotIn('empleados.id', $sco->keys())));
    }

    /** @return Builder<Empleado> */
    private function visibles(Alcance $alcance): Builder
    {
        $query = Empleado::query();
        $oficinas = $alcance->oficinasVisibles();

        return $oficinas === null ? $query : $query->whereIn('empleados.oficina_id', $oficinas !== [] ? $oficinas : [0]);
    }

    /** Legajo exacto si son dígitos (o DNI, solo para RRHH); si no, cada palabra en apellido o nombre. */
    private function filtrarTexto(Builder $query, string $texto, bool $conDni): void
    {
        if (ctype_digit($texto)) {
            $query->where(function ($q) use ($texto, $conDni) {
                $q->where('empleados.legajo', (int) $texto);
                if ($conDni) {
                    $q->orWhere('empleados.numero_documento', $texto);
                }
            });

            return;
        }

        $like = $this->like();
        $patrones = array_map(fn (string $palabra) => '%'.self::escaparLike($palabra).'%', preg_split('/[\s,]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $enSco = $this->datosSco->idsPorNombre($patrones);
        $query->where(fn ($q) => $q
            ->where(function ($q) use ($patrones, $like) {
                foreach ($patrones as $patron) {
                    $q->where(fn ($q) => $q->where('empleados.apellido', $like, $patron)->orWhere('empleados.nombre', $like, $patron));
                }
            })
            ->when($enSco->isNotEmpty(), fn ($q) => $q->orWhereIn('empleados.id', $enSco)));
    }
}
