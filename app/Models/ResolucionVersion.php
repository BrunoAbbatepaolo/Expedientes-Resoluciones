<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Copia de cómo estaba una resolución antes de una modificación (ver Services\Resoluciones\Versiones).
 * Solo se crea: no se edita ni se borra.
 */
class ResolucionVersion extends Model
{
    public const UPDATED_AT = null;

    /** Lo que se copia de la resolución en cada versión. */
    public const CAMPOS = ['tipo', 'numero_exp', 'numero_resolucion', 'fecha', 'cod_barrio', 'cod_casa', 'barrio', 'plantilla', 'documento_html', 'datos'];

    protected $table = 'resolucion_versiones';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['datos' => 'array'];
    }

    /** @return BelongsTo<Resolucion, $this> */
    public function resolucion(): BelongsTo
    {
        return $this->belongsTo(Resolucion::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ResolucionPase, $this> */
    public function rechazo(): BelongsTo
    {
        return $this->belongsTo(ResolucionPase::class, 'resolucion_pase_id');
    }
}
