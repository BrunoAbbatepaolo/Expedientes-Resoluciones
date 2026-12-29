<?php

namespace App\Models\Mitiv;

use App\Services\Personal\DatosSco;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consultas de empleados de mitiv. Lo que se lee sale con los datos del SCO, que son los que valen
 * (docs/spec-personal-sco.md, sección 2). Se hace acá para que ninguna pantalla se lo pueda saltear.
 *
 * @extends Builder<Empleado>
 */
class EmpleadoBuilder extends Builder
{
    private bool $conSco = true;

    /** Los datos tal como están en mitiv, para compararlos con el SCO. */
    public function soloMitiv(): static
    {
        $this->conSco = false;

        return $this;
    }

    public function getModels($columns = ['*'])
    {
        $modelos = parent::getModels($columns);
        if ($this->conSco) {
            app(DatosSco::class)->aplicar($modelos);
        }

        return $modelos;
    }
}
