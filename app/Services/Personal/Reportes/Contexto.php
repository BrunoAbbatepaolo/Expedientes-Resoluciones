<?php

namespace App\Services\Personal\Reportes;

use App\Models\PersonalCategoria;
use App\Models\PersonalCodigo;
use App\Models\PersonalEmpleado;
use App\Models\PersonalOficina;
use Carbon\CarbonImmutable;

/**
 * Lo que comparten las filas de una corrida: la fecha de cálculo y los nombres que salen de otras tablas. Se buscan
 * acá y no con join porque una persona puede estar activa y pasiva a la vez, y el join duplicaría sus importes.
 */
final class Contexto
{
    /** @var array<int, float>|null */
    private ?array $basicos = null;

    /** @var array<int, string|null>|null */
    private ?array $oficinas = null;

    /** @var array<int, array{?string, ?string}>|null */
    private ?array $codigos = null;

    /** @var array<string, string|null>|null */
    private ?array $personas = null;

    public function __construct(public readonly CarbonImmutable $referencia) {}

    public function basico(?int $categoria): float
    {
        $this->basicos ??= PersonalCategoria::pluck('basico', 'categoria')->map(fn ($basico) => (float) $basico)->all();

        return $this->basicos[$categoria] ?? 0.0;
    }

    /** Nombre del departamento, o su código si no está en la tabla. */
    public function oficina(?int $codigo): string
    {
        $this->oficinas ??= PersonalOficina::where('subcodigo', 0)->pluck('nombre', 'codigo')->all();

        return $this->oficinas[$codigo] ?? (string) $codigo;
    }

    public function descripcion(?int $codigo): string
    {
        return $this->codigo($codigo)[1] ?? '';
    }

    /** R (retención), A (asignación) o vacío si el código no está en la tabla. */
    public function tipo(?int $codigo): string
    {
        return $this->codigo($codigo)[0] ?? '';
    }

    /** Si está activa y pasiva, vale el nombre de la activa. */
    public function persona(string $situacion, int $legajo): string
    {
        $this->personas ??= PersonalEmpleado::orderByDesc('estado')->toBase()->get(['situacion', 'legajo', 'nombre']) // pasivo, activo
            ->mapWithKeys(fn ($e) => ["$e->situacion|$e->legajo" => $e->nombre])->all();

        return $this->personas["$situacion|$legajo"] ?? '';
    }

    /** @return array{?string, ?string} */
    private function codigo(?int $codigo): array
    {
        $this->codigos ??= PersonalCodigo::toBase()->get(['codigo', 'tipo', 'descripcion'])
            ->mapWithKeys(fn ($c) => [$c->codigo => [$c->tipo, $c->descripcion]])->all();

        return $this->codigos[$codigo] ?? [null, null];
    }
}
