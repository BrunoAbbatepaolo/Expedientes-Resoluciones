<?php

namespace App\Traits;

use App\Models\Audit;
use Illuminate\Database\DatabaseTransactionRecord;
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

        // Se espera al commit de la transacción abierta en la conexión del modelo (p. ej. mysql_admin): si esa
        // transacción se deshace, el cambio no existió y no se audita. No se usa afterCommit(): Laravel engancha el
        // callback a la última transacción abierta de CUALQUIER conexión, y un rollback en otra base perdería la
        // auditoría de un cambio que sí quedó guardado. Sin transacción en la conexión del modelo, el cambio ya
        // está guardado y se audita en el momento.
        $transaccion = self::transaccionAbierta($this->getConnectionName());

        $transaccion
            ? $transaccion->addCallback(static fn () => self::grabarAuditoria($payload))
            : self::grabarAuditoria($payload);
    }

    /**
     * Graba el registro. Si la base de la auditoría tiene una transacción abierta de otro proceso (el cambio
     * auditado está en otra base y ya quedó guardado), se graba cuando esa transacción termina, se confirme o
     * se deshaga: así su rollback no se lleva la auditoría.
     */
    private static function grabarAuditoria(array $payload): void
    {
        $raiz = self::transaccionAbierta((new Audit)->getConnectionName(), raiz: true);
        $crear = static function () use ($payload): void {
            Audit::create($payload);
        };

        if ($raiz === null) {
            $crear();

            return;
        }

        $raiz->addCallback($crear);
        $raiz->addCallbackForRollback($crear);
    }

    /** La transacción abierta (la más interna, o la de más afuera con $raiz) de una conexión, o null si no hay. */
    private static function transaccionAbierta(?string $conexion, bool $raiz = false): ?DatabaseTransactionRecord
    {
        $nombre = DB::connection($conexion)->getName();
        // callbackApplicableTransactions(): en los tests deja afuera la transacción que envuelve a cada test.
        $abiertas = app('db.transactions')->callbackApplicableTransactions()
            ->filter(fn (DatabaseTransactionRecord $t) => $t->connection === $nombre)
            ->values();

        return $raiz ? $abiertas->first() : $abiertas->last();
    }

    public function audits()
    {
        return $this->morphMany(Audit::class, 'auditable');
    }
}
