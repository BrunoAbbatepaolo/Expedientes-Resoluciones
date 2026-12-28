<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Horas extras históricas del SCO (hsex). */
class PersonalHoraExtra extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_horas_extras';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'modificado_sco' => 'date',
        ];
    }
}
