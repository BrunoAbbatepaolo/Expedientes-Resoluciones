<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Código de retención o asignación (retasi). */
class PersonalCodigo extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_codigos';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'modificado_sco' => 'date',
        ];
    }
}
