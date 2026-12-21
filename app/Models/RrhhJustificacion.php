<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Justificación de una falta calculada por SiRex (ver Services\Rrhh\Justificaciones). Una por empleado y día;
 * el rechazo es definitivo.
 *
 * @property int $id
 * @property int $empleado_id
 * @property Carbon $fecha
 * @property string $motivo
 * @property string $estado
 * @property int $user_id
 * @property int|null $resuelta_por_user_id
 * @property Carbon|null $resuelta_at
 * @property string|null $respuesta
 * @property-read User|null $user
 * @property-read User|null $resueltaPor
 */
class RrhhJustificacion extends Model
{
    use Auditable;

    public const PENDIENTE = 'pendiente';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    protected $connection = 'mysql_admin';

    protected $table = 'rrhh_justificaciones';

    protected $fillable = ['empleado_id', 'fecha', 'motivo', 'estado', 'user_id', 'resuelta_por_user_id', 'resuelta_at', 'respuesta'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'resuelta_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resueltaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por_user_id');
    }
}
