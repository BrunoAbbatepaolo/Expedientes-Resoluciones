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
}
