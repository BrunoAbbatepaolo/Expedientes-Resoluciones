<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Inasistencia histórica del SCO (ausen); la asistencia vigente es la de RRHH. */
class PersonalInasistencia extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_inasistencias';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'modificado_sco' => 'date',
        ];
    }
}
