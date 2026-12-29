<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fila del SCO que no entró ('rechazada') o entró con un dato vacío ('aviso') en la última importación. */
class PersonalRechazo extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_rechazos';

    protected $guarded = [];

    public $timestamps = false;
}
