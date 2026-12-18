<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    protected $fillable = [
        'oficina_id',
        'title',
        'description',
        'due_date',
        'color',
        'assigned_to',
        'created_by',
        'user_id',
        'is_completed',
    ];

    protected $casts = [
        'due_date' => 'date',
        'is_completed' => 'boolean',
    ];

    /** @param  Builder<self>  $query */
    public function scopeDeOficina(Builder $query, int $oficinaId): Builder
    {
        return $query->where('oficina_id', $oficinaId);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
