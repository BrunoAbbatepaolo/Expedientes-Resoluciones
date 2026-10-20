<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Oficina extends Model
{
    use HasFactory;

    protected $connection = 'mysql_admin';

    protected $table = 'oficinas';

    protected $fillable = [
        'cod_area',
        'nombre',
        'codigo',
        'mitiv_oficina_id',
        'numera_resoluciones',
    ];

    protected function casts(): array
    {
        return ['mitiv_oficina_id' => 'integer', 'numera_resoluciones' => 'boolean'];
    }

    /**
     * Ids de las oficinas que llevan el correlativo de resoluciones (DESPACHO / SECRETARÍA GENERAL). Vacío = ninguna
     * marcada: cualquiera numera, como antes de existir la marca.
     *
     * @return list<int>
     */
    public static function numeradorasDeResoluciones(): array
    {
        return static::query()->where('numera_resoluciones', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'cod_area', 'codigo');
    }

    public function expedientes(): HasMany
    {
        return $this->hasMany(Expediente::class, 'cod_oficina', 'codigo')
            ->where('cod_area', $this->cod_area);
    }
}
