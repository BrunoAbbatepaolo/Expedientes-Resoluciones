<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $nombre
 * @property int|null $oficina_id
 */
class Permiso extends Model
{
    // Importante: esta tabla vive en mysql_admin
    protected $connection = 'mysql_admin';

    protected $table = 'permisos';

    protected $fillable = [
        'user_id',
        'nombre',
        'oficina_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function oficina(): BelongsTo
    {
        return $this->belongsTo(Oficina::class, 'oficina_id');
    }

    public static function oficinaAsignada(?int $userId): ?self
    {
        if (! $userId) {
            return null;
        }

        return static::query()
            ->where('user_id', $userId)
            ->where('nombre', 'oficina_asignada')
            ->first();
    }

    /** Fija la oficina principal (la más vieja de sus membresías); si no tenía ninguna, la crea. */
    public static function setOficinaAsignada(int $userId, int $oficinaId): self
    {
        $principal = static::query()->where('user_id', $userId)->where('nombre', 'oficina_asignada')->orderBy('id')->first();
        if ($principal === null) {
            return static::query()->create(['user_id' => $userId, 'nombre' => 'oficina_asignada', 'oficina_id' => $oficinaId]);
        }

        // Si ya pertenecía a esa oficina como secundaria, se intercambian: la vieja principal queda como secundaria.
        // La secundaria pasa por null para no chocar con el índice único (user_id, nombre, oficina_id).
        $secundaria = static::query()->where('user_id', $userId)->where('nombre', 'oficina_asignada')->where('oficina_id', $oficinaId)
            ->whereKeyNot($principal->id)->first();
        $anterior = $principal->oficina_id;

        static::query()->getConnection()->transaction(function () use ($principal, $secundaria, $oficinaId, $anterior) {
            $secundaria?->update(['oficina_id' => null]);
            $principal->update(['oficina_id' => $oficinaId]);
            $secundaria?->update(['oficina_id' => $anterior]);
        });

        return $principal;
    }

    /** Suma una oficina más al usuario (multi-oficina). No duplica si ya pertenece. */
    public static function agregarOficina(int $userId, int $oficinaId): self
    {
        return static::query()->firstOrCreate(['user_id' => $userId, 'nombre' => 'oficina_asignada', 'oficina_id' => $oficinaId]);
    }

    /** Quita una oficina y los permisos propios de esa oficina. Nunca deja al usuario sin oficina. */
    public static function quitarOficina(int $userId, int $oficinaId): void
    {
        $membresias = static::query()->where('user_id', $userId)->where('nombre', 'oficina_asignada');
        if ((clone $membresias)->count() <= 1) {
            throw new \DomainException('El usuario tiene que pertenecer al menos a una oficina.');
        }

        static::query()->where('user_id', $userId)->where('oficina_id', $oficinaId)->delete();
    }
}
