<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Retención o asignación de un mes (noreas). */
class PersonalNovedad extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_novedades';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'modificado_sco' => 'date',
            'sin_empleado' => 'boolean',
            'codigo_desconocido' => 'boolean',
        ];
    }

    /**
     * Último mes con novedades que no pasa la fecha de la exportación: en el SCO hay períodos cargados hasta 2055.
     *
     * @return array{int, int}|null [año, mes]
     */
    public static function ultimoPeriodo(): ?array
    {
        $hasta = PersonalImportacion::ultima()->fecha_datos ?? now();
        $ultima = self::query()
            ->where(fn ($q) => $q->where('anio', '<', $hasta->year)->orWhere(fn ($q) => $q->where('anio', $hasta->year)->where('mes', '<=', $hasta->month)))
            ->orderByDesc('anio')->orderByDesc('mes')->toBase()->first(['anio', 'mes']);

        return $ultima === null ? null : [(int) $ultima->anio, (int) $ultima->mes];
    }
}
