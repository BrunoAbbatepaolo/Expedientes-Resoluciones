<?php

namespace App\Traits;

use App\Models\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait Auditable
{
    public static function bootAuditable()
    {
        static::created(function ($model) {
            $model->recordAudit('created', [], $model->getAttributes());
        });

        static::updating(function ($model) {
            $dirty = $model->getDirty();
            $old = array_intersect_key($model->getOriginal(), $dirty);
            $model->recordAudit('updated', $old, $dirty);
        });

        static::deleted(function ($model) {
            $model->recordAudit('deleted', $model->getOriginal(), []);
        });
    }

    /**
     * Claves que nunca se guardan en la auditoría: las ocultas del modelo, claves y tokens, y las que el modelo
     * excluya en $auditoriaExcluye (p. ej. textos largos).
     */
    private function sinSecretos(array $valores): array
    {
        $secretos = array_merge($this->getHidden(), ['password', 'remember_token'], $this->auditoriaExcluye ?? []);

        return array_diff_key($valores, array_flip($secretos));
    }

    public function recordAudit($event, $old, $new): void
    {
        $payload = [
            'auditable_type' => get_class($this),
            'auditable_id' => $this->getKey(),
            'event' => $event,
            'old_values' => $this->sinSecretos((array) $old),
            'new_values' => $this->sinSecretos((array) $new),
            'user_id' => Auth::id(),
            'ip_address' => request()->ip(),
        ];

        // Se difiere al commit de la conexión del modelo (p. ej. mysql_admin) para no dejar auditoría si hay rollback.
        DB::connection($this->getConnectionName())->afterCommit(static function () use ($payload): void {
            Audit::create($payload);
        });
    }

    public function audits()
    {
        return $this->morphMany(Audit::class, 'auditable');
    }
}
