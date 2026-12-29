<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Una corrida de personal:importar.
 *
 * @property int $id
 * @property string $servidor
 * @property Carbon $fecha_datos
 * @property int|null $user_id
 * @property array<string, array<string, int>> $resultado
 * @property array<string, array<string, int>> $avisos
 */
class PersonalImportacion extends Model
{
    protected $connection = 'mysql_admin';

    protected $table = 'personal_importaciones';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fecha_datos' => 'date', 'resultado' => 'array', 'avisos' => 'array'];
    }

    public static function ultima(): ?self
    {
        return self::query()->latest('id')->first();
    }
}
