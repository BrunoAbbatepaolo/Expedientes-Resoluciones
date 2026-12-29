<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de quién abrió la ficha de Personal (haberes) de una persona. */
class PersonalAcceso extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_accesos';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'situacion', 'legajo'];
}
