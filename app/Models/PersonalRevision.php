<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Diferencia entre el SCO y mitiv que alguien ya miró. Vale mientras no cambien los dos valores guardados.
 *
 * @property int $id
 * @property string $clave
 * @property string $campo
 * @property string|null $valor_sco
 * @property string|null $valor_mitiv
 * @property string|null $nota
 * @property int $user_id
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
class PersonalRevision extends Model
{
    use Auditable;

    protected $connection = 'mysql_admin';

    protected $table = 'personal_revisiones';

    protected $fillable = ['clave', 'campo', 'valor_sco', 'valor_mitiv', 'nota', 'user_id'];

    /** Datos personales: la auditoría la ve quien administra, que puede no tener acceso a Personal. Alcanza con la clave. */
    protected array $auditoriaExcluye = ['valor_sco', 'valor_mitiv', 'nota'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
