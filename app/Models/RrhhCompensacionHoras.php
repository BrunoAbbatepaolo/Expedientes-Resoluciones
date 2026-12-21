<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Falta de un contratado compensada con horas devueltas (ver Services\Rrhh\HorasDevueltas). Una por empleado y día.
 *
 * @property int $id
 * @property int $empleado_id
 * @property Carbon $fecha
 * @property int $minutos
 * @property int $user_id
 */
class RrhhCompensacionHoras extends Model
{
    use Auditable;

    protected $connection = 'mysql_admin';

    protected $table = 'rrhh_compensaciones_horas';

    protected $fillable = ['empleado_id', 'fecha', 'minutos', 'user_id'];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }
}
