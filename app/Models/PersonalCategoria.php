<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Categoría con su básico y valores de horas extras (imca). */
class PersonalCategoria extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_categorias';

    protected $guarded = [];
}
