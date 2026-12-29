<?php

namespace App\Services\Personal\Reportes;

use App\Models\PersonalCodigo;
use App\Models\PersonalEmpleado;
use App\Models\PersonalFamiliar;
use App\Models\PersonalNovedad;
use App\Models\PersonalOficina;
use App\Models\PersonalTipoInasistencia;
use App\Services\Personal\Antiguedad;
use App\Services\Personal\Situaciones;
use App\Services\Rrhh\Hora;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** Corre cualquier reporte del Catalogo: consulta, filtra, ordena, agrupa y suma. */
final class Motor
{
    /** Columnas que se suman: fuente => [columna del reporte => campo]. */
    private const SUMABLES = ['novedades' => ['monto' => 'monto'], 'familiares' => ['ayuda_escolar' => 'monto_ayuda']];

    /**
     * @param  array<string, string>  $filtros  ya validados (Filtros::validar)
     * @param  list<string>|null  $columnas  null = las del reporte
     * @param  int|null  $limite  máximo de filas a devolver; las sumas y el total son siempre de todas
     * @return array{columnas: array<string, string>, grupos: list<array{titulo: ?string, filas: list<list<mixed>>, sumas: array<string, float>}>, total: int, sumas: array<string, float>, truncado: bool, referencia: CarbonImmutable}
     */
    public function ejecutar(Reporte $reporte, array $filtros = [], ?string $orden = null, ?string $agrupar = null, ?array $columnas = null, ?int $limite = null): array
    {
        $filtros = $reporte->fijos + $filtros;
        $c = new Contexto(isset($filtros['referencia']) ? CarbonImmutable::parse($filtros['referencia']) : Hora::hoy());

        $disponibles = Columnas::para($reporte->fuente);
        $elegidas = array_values(array_intersect($columnas ?? [], array_keys($disponibles))) ?: $reporte->columnas;
        $orden = isset($reporte->ordenes[$orden]) ? $orden : array_key_first($reporte->ordenes);
        $agrupar = isset($reporte->agrupaciones[$agrupar]) ? $agrupar : null;
        $sumables = array_intersect_key(self::SUMABLES[$reporte->fuente] ?? [], array_flip($elegidas));

        $filas = $this->filtrarCalculados($this->filas($reporte->fuente, $filtros, $c), $filtros, $c)
            ->sortBy(fn ($f) => $this->claveOrden($orden, $reporte->fuente, $f, $c))->values();

        $quedan = $limite ?? PHP_INT_MAX;
        $grupos = [];
        foreach ($filas->groupBy(fn ($f) => $agrupar ? $this->grupo($agrupar, $f, $c)[0] : '')->sortKeys() as $delGrupo) {
            if ($quedan <= 0) {
                break;
            }
            $visibles = $delGrupo->take($quedan);
            $quedan -= $visibles->count();
            $grupos[] = [
                'titulo' => $agrupar ? $this->grupo($agrupar, $delGrupo->first(), $c)[1] : null,
                'filas' => $visibles->map(fn ($f) => array_map(fn ($col) => $disponibles[$col][1]($f, $c), $elegidas))->values()->all(),
                'sumas' => $this->sumar($reporte->fuente, $delGrupo, $sumables, $c),
            ];
        }

        return [
            'columnas' => array_combine($elegidas, array_map(fn ($col) => $disponibles[$col][0], $elegidas)),
            'grupos' => $grupos,
            'total' => $filas->count(),
            'sumas' => $this->sumar($reporte->fuente, $filas, $sumables, $c),
            'truncado' => $limite !== null && $filas->count() > $limite,
            'referencia' => $c->referencia,
        ];
    }

    /** @return Collection<int, covariant object> */
    private function filas(string $fuente, array $f, Contexto $c): Collection
    {
        return match ($fuente) {
            'personal' => $this->empleados('activo', $f),
            'pasivos' => $this->empleados('pasivo', $f),
            'novedades' => $this->novedades($f, $c),
            'familiares' => $this->iguales(PersonalFamiliar::query(), $f, ['situacion', 'legajo', 'codigo'])->get(),
            'oficinas' => PersonalOficina::all(),
            'codigos' => $this->iguales(PersonalCodigo::query(), $f, ['tipo'])->get(),
            'tipos_inasistencia' => PersonalTipoInasistencia::all(),
            default => throw new InvalidArgumentException("Fuente desconocida: $fuente"),
        };
    }

    /** @return Collection<int, PersonalEmpleado> */
    private function empleados(string $estado, array $f): Collection
    {
        $q = $this->iguales(PersonalEmpleado::where('estado', $estado), $f, ['situacion', 'oficina', 'sexo'])
            ->when($f['cat_desde'] ?? null, fn ($q, $v) => $q->where('categoria', '>=', (int) $v))
            ->when($f['cat_hasta'] ?? null, fn ($q, $v) => $q->where('categoria', '<=', (int) $v))
            ->when($f['ingreso_desde'] ?? null, fn ($q, $v) => $q->whereDate('fecha_ingreso', '>=', $v))
            ->when($f['ingreso_hasta'] ?? null, fn ($q, $v) => $q->whereDate('fecha_ingreso', '<=', $v));

        // "Sin vales" y "sin bono" incluyen a quien no tiene el dato cargado.
        foreach (['vales' => 'vales', 'bono' => 'bono_maternal'] as $filtro => $columna) {
            if (isset($f[$filtro])) {
                $q->where(fn ($q) => $q->where($columna, false)->orWhereNull($columna));
            }
        }

        return $q->get();
    }

    /** Sin modelos: un año son hasta 25.000 filas. */
    private function novedades(array $f, Contexto $c): Collection
    {
        return $this->iguales(PersonalNovedad::query(), $f, ['anio', 'mes', 'situacion', 'codigo', 'legajo'])->toBase()->get()
            ->when(isset($f['tipo']), fn (Collection $filas) => $filas->filter(fn ($n) => $c->tipo($n->codigo) === $f['tipo']));
    }

    /**
     * @template T of Builder
     *
     * @param  T  $q
     * @param  list<string>  $campos
     * @return T
     */
    private function iguales(Builder $q, array $f, array $campos): Builder
    {
        return $q->where(array_intersect_key($f, array_flip($campos)));
    }

    /** Filtros sobre datos que no están en una columna: edad, antigüedad, mes de cumpleaños y extensión horaria. */
    private function filtrarCalculados(Collection $filas, array $f, Contexto $c): Collection
    {
        if (isset($f['edad_min']) || isset($f['edad_max'])) {
            $filas = $filas->filter(function ($e) use ($f, $c) {
                $edad = Antiguedad::edad($e->fecha_nacimiento, $c->referencia);

                return $edad !== null && $edad >= (int) ($f['edad_min'] ?? 0) && $edad <= (int) ($f['edad_max'] ?? PHP_INT_MAX);
            });
        }
        if (isset($f['antiguedad_anios'])) {
            $filas = $filas->filter(fn ($e) => Columnas::antiguedadTotal($e, $c)[0] === (int) $f['antiguedad_anios']);
        }
        if (isset($f['mes_nacimiento'])) {
            $filas = $filas->filter(fn ($e) => $e->fecha_nacimiento?->month === (int) $f['mes_nacimiento']);
        }
        if (isset($f['ext_horaria'])) {
            [, $extension, $dedicacion] = Filtros::EXTENSIONES[$f['ext_horaria']];
            $filas = $filas->filter(fn ($e) => rtrim((string) $e->extension_horaria, ' %') === $extension
                && ($dedicacion === null || $e->dedicacion_funcional === $dedicacion));
        }

        return $filas;
    }

    /**
     * Retenciones y asignaciones no se suman entre sí: si hay de los dos tipos, no hay suma.
     *
     * @param  array<string, string>  $sumables
     * @return array<string, float>
     */
    private function sumar(string $fuente, Collection $filas, array $sumables, Contexto $c): array
    {
        if ($sumables === [] || $filas->isEmpty()
            || ($fuente === 'novedades' && $filas->map(fn ($f) => $c->tipo($f->codigo))->unique()->count() > 1)) {
            return [];
        }

        return array_map(fn (string $campo) => round((float) $filas->sum(fn ($f) => (float) $f->$campo), 2), $sumables);
    }

    /** Las fechas vacías van al final. */
    private function claveOrden(string $orden, string $fuente, object $f, Contexto $c): string
    {
        $persona = isset($f->legajo) ? sprintf('%08d%s', $f->legajo, $f->situacion) : '';
        $nombre = fn () => mb_strtolower((string) match ($fuente) {
            'novedades' => $c->persona($f->situacion, $f->legajo),
            'codigos' => $f->descripcion,
            default => $f->nombre,
        });

        return match ($orden) {
            'legajo' => $persona,
            'nombre' => '',
            'oficina' => sprintf('%05d', $f->oficina),
            'categoria' => sprintf('%05d', $f->categoria),
            'ingreso' => $f->fecha_ingreso?->format('Ymd') ?? '9',
            'baja' => $f->fecha_baja?->format('Ymd') ?? '99999999',
            'cumple' => $f->fecha_nacimiento?->format('md') ?? '9999',
            'antiguedad' => vsprintf('%03d%02d%02d', array_map(fn ($maximo, $valor) => $maximo - $valor, [999, 99, 99], Columnas::antiguedadTotal($f, $c))),
            'edad' => sprintf('%03d', 999 - (Antiguedad::edad($f->fecha_nacimiento, $c->referencia) ?? 0)),
            'codigo' => sprintf('%06d%05d', $f->codigo, $f->subcodigo ?? 0),
            'monto' => sprintf('%014d', 10 ** 13 - (int) round((float) $f->monto * 100)),
            default => '',
        }.'|'.($orden === 'legajo' || $orden === 'codigo' ? '' : $nombre()).'|'.$persona.sprintf('%04d%02d%06d', $f->anio ?? 0, $f->mes ?? 0, $f->codigo ?? 0);
    }

    /** @return array{string, string} clave para ordenar los grupos y título */
    private function grupo(string $agrupar, object $f, Contexto $c): array
    {
        return match ($agrupar) {
            'oficina' => [sprintf('%05d', $f->oficina), $f->oficina === null ? 'Sin oficina' : 'Oficina '.$f->oficina.' - '.$c->oficina($f->oficina)],
            'situacion' => [$f->situacion, Situaciones::nombre($f->situacion)],
            'categoria' => [sprintf('%05d', $f->categoria), $f->categoria === null ? 'Sin categoría' : "Categoría $f->categoria"],
            'codigo' => [sprintf('%06d', $f->codigo), "Código $f->codigo - ".($c->descripcion($f->codigo) ?: 'Sin descripción')],
            'parentesco' => [sprintf('%06d', $f->codigo), $c->descripcion($f->codigo) ?: "Código $f->codigo"],
            'empleado' => [sprintf('%08d%s', $f->legajo, $f->situacion), trim("Legajo $f->situacion-$f->legajo ".$c->persona($f->situacion, $f->legajo))],
            'tipo' => [$c->tipo($f->codigo) ?: 'Z', Filtros::TIPOS[$c->tipo($f->codigo)] ?? 'Códigos que no están en la tabla'],
            'periodo' => [sprintf('%04d%02d', $f->anio, $f->mes), sprintf('%02d/%d', $f->mes, $f->anio)],
            default => ['', ''],
        };
    }
}
