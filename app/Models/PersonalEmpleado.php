<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Legajo del SCO, activo (demp) o pasivo (empbaj). El mismo legajo en otra situación es otra persona.
 *
 * @property int $id
 * @property string $situacion
 * @property int $legajo
 * @property string $estado
 * @property string|null $nombre
 * @property string|null $documento
 * @property string|null $cuil
 * @property string|null $domicilio
 * @property Carbon|null $fecha_nacimiento
 * @property Carbon|null $fecha_ingreso
 * @property int $publicos_anios servicios públicos reconocidos
 * @property int $publicos_meses
 * @property int $publicos_dias
 * @property int|null $categoria
 * @property int|null $categoria_interina
 * @property int|null $mitiv_empleado_id
 */
class PersonalEmpleado extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_empleados';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'fecha_ingreso' => 'date',
            'inicio_transitoriedad' => 'date',
            'inicio_permanencia' => 'date',
            'vencimiento' => 'date',
            'permanencia_desde' => 'date',
            'permanencia_hasta' => 'date',
            'fecha_baja' => 'date',
            'modificado_sco' => 'date',
            'vales' => 'boolean',
            'bono_maternal' => 'boolean',
            'licencias_adeudadas' => 'array',
        ];
    }
}
