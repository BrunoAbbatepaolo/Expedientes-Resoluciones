<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Oficina de Personal en el SCO (no reemplaza al catálogo de RRHH). */
class PersonalOficina extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_oficinas';

    protected $guarded = [];
}
