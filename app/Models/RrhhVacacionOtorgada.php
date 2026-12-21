<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Días de vacaciones que una resolución otorga a un contratado (los contratados no tienen vacaciones por
 * antigüedad). Los carga RRHH con permiso de editar.
 *
 * @property int $id
 * @property int $empleado_id
 * @property int $periodo
 * @property int $dias
 * @property string $resolucion
 * @property string|null $observacion
 * @property int $user_id
 * @property-read User|null $user
 */
class RrhhVacacionOtorgada extends Model
{
    use Auditable;

    protected $connection = 'mysql_admin';

    protected $table = 'rrhh_vacaciones_otorgadas';

    protected $fillable = ['empleado_id', 'periodo', 'dias', 'resolucion', 'observacion', 'user_id'];

    protected function casts(): array
    {
        return ['periodo' => 'integer', 'dias' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
