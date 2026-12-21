<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pase de una resolución de una oficina a otra (docs/plan-pases-resoluciones-expedientes.md).
 * enviado → aceptado | rechazado; enviado → cancelado. Aceptado y sin finalizar = "Pendientes" del destino.
 * Las oficinas y los usuarios están en mysql_admin: las relaciones con ellos se cargan aparte (sin join).
 */
class ResolucionPase extends Model
{
    use Auditable;

    public const ENVIADO = 'enviado';

    public const ACEPTADO = 'aceptado';

    public const RECHAZADO = 'rechazado';

    public const CANCELADO = 'cancelado';

    /** Estados en los que la resolución "está" en la oficina destino (o en camino): no se puede volver a enviar. */
    public const ACTIVOS = [self::ENVIADO, self::ACEPTADO];

    public const MOTIVOS = [
        'cumplimiento' => 'Copia para cumplimiento',
        'conocimiento' => 'Para conocimiento',
    ];

    /** Sin número: va a una oficina numeradora, que le asigna el número y la devuelve (no la edita). */
    public const NUMERAR = 'numerar';

    public const MOTIVO_NUMERAR = 'Para asignar número';

    protected $table = 'resolucion_pases';

    protected $fillable = [
        'resolucion_id',
        'oficina_origen_id',
        'oficina_destino_id',
        'usuario_envia_id',
        'usuario_recibe_id',
        'motivo',
        'observacion',
        'observacion_recepcion',
        'estado',
        'fecha_envio',
        'fecha_recepcion',
        'asignado_a_user_id',
        'finalizado_at',
        'finalizado_por_user_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_envio' => 'datetime',
            'fecha_recepcion' => 'datetime',
            'finalizado_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Resolucion, $this> */
    public function resolucion(): BelongsTo
    {
        return $this->belongsTo(Resolucion::class);
    }

    public function oficinaOrigen(): BelongsTo
    {
        return $this->belongsTo(Oficina::class, 'oficina_origen_id');
    }

    public function oficinaDestino(): BelongsTo
    {
        return $this->belongsTo(Oficina::class, 'oficina_destino_id');
    }

    public function usuarioEnvia(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_envia_id');
    }

    public function usuarioRecibe(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_recibe_id');
    }

    public function finalizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalizado_por_user_id');
    }

    public function asignadoA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_a_user_id');
    }

    /** Bandeja de entrada: enviados a la oficina, todavía sin aceptar ni rechazar. */
    public function scopeEntrantesDe(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_destino_id', $oficinaId)->where('estado', self::ENVIADO);
    }

    /** Lo que la oficina tiene que atender: entrantes (por recibir) o pendientes (recibidos sin resolver). */
    public function scopePorAtenderDe(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_destino_id', $oficinaId)
            ->where(fn ($q) => $q->where('estado', self::ENVIADO)
                ->orWhere(fn ($q) => $q->where('estado', self::ACEPTADO)->whereNull('finalizado_at')));
    }

    /** Pendientes de trabajar: aceptados por la oficina y sin finalizar. */
    public function scopePendientesDe(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_destino_id', $oficinaId)->where('estado', self::ACEPTADO)->whereNull('finalizado_at');
    }

    /**
     * Rechazos que la oficina que envió todavía tiene que atender: el rechazo es el último pase de la resolución
     * (deja de estarlo al reenviarla) y la resolución no se eliminó.
     */
    public function scopeRechazadasDe(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_origen_id', $oficinaId)->where('estado', self::RECHAZADO)
            ->whereHas('resolucion')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('resolucion_pases as posterior')
                ->whereColumn('posterior.resolucion_id', 'resolucion_pases.resolucion_id')
                ->whereColumn('posterior.id', '>', 'resolucion_pases.id'));
    }

    /** Constancia de la oficina que envió: todos sus pases, en cualquier estado. */
    public function scopeEnviadosPor(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_origen_id', $oficinaId);
    }

    /** ¿La tiene todavía la oficina destino (en camino o aceptada sin finalizar)? Finalizada vuelve a ser de su dueña. */
    public function enCurso(): bool
    {
        return $this->estado === self::ENVIADO || ($this->estado === self::ACEPTADO && $this->finalizado_at === null);
    }

    public function scopeEnCurso(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('estado', self::ENVIADO)
            ->orWhere(fn ($q) => $q->where('estado', self::ACEPTADO)->whereNull('finalizado_at')));
    }

    public function motivoTexto(): string
    {
        if ($this->motivo === self::NUMERAR) {
            return self::MOTIVO_NUMERAR;
        }

        return self::MOTIVOS[$this->motivo] ?? $this->motivo;
    }
}
