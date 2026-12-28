<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tipo de inasistencia del SCO (codigo). */
class PersonalTipoInasistencia extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_tipos_inasistencia';

    protected $guarded = [];
}
