<?php

namespace App\Services\Personal;

use App\Enums\ModoPersonal;
use App\Models\PersonalEmpleado;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Categorías del SCO de los empleados vinculados con mitiv: son las que valen en RRHH (docs/spec-personal-sco.md, sección 2).
 * Con el módulo Personal apagado no consulta nada y RRHH sigue con las de mitiv.
 */
class CategoriasSco
{
    /**
     * Solo quienes tienen categoría titular en el SCO. Quien figura activo y pasivo lleva la del activo.
     *
     * @param  list<int>|null  $empleados  ids de mitiv; null = todos
     * @return Collection<int, PersonalEmpleado> id de mitiv => categoria y categoria_interina
     */
    public function porEmpleado(?array $empleados = null): Collection
    {
        if (! ModoPersonal::actual()->visible()) {
            return collect();
        }

        return $this->vinculados()
            ->when($empleados !== null, fn (Builder $q) => $q->whereIn('mitiv_empleado_id', $empleados))
            ->orderByDesc('estado') // pasivo antes que activo: keyBy se queda con el último
            ->get(['mitiv_empleado_id', 'categoria', 'categoria_interina', 'estado'])
            ->keyBy('mitiv_empleado_id');
    }

    /** @return Collection<int, int> categorías titulares en uso */
    public function enUso(): Collection
    {
        return ModoPersonal::actual()->visible() ? $this->vinculados()->distinct()->pluck('categoria') : collect();
    }

    /** @return Builder<PersonalEmpleado> */
    private function vinculados(): Builder
    {
        return PersonalEmpleado::query()->whereNotNull('mitiv_empleado_id')->whereNotNull('categoria');
    }
}
