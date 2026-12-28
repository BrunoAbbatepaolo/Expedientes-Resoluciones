<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Familiar a cargo (asig). */
class PersonalFamiliar extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_familiares';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'modificado_sco' => 'date',
            'inicio_escolar' => 'boolean',
            'fin_escolar' => 'boolean',
            'sin_empleado' => 'boolean',
        ];
    }
}
