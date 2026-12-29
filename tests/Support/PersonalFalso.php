<?php

namespace Tests\Support;

use App\Models\Permiso;
use App\Models\PersonalCodigo;
use App\Models\PersonalEmpleado;
use App\Models\PersonalFamiliar;
use App\Models\PersonalNovedad;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Filas inventadas de las tablas personal_*, como las deja la importación. */
class PersonalFalso
{
    private const HUELLA = '00000000000000000000000000000000';

    public static function empleado(array $datos = []): PersonalEmpleado
    {
        return PersonalEmpleado::create($datos + ['situacion' => 'P', 'legajo' => 984, 'estado' => 'activo', 'nombre' => 'GOMEZ ANA', 'huella' => self::HUELLA])->refresh();
    }

    public static function novedad(array $datos = []): PersonalNovedad
    {
        return PersonalNovedad::create($datos + ['anio' => 2026, 'mes' => 11, 'situacion' => 'P', 'legajo' => 984, 'codigo' => 160, 'monto' => 100, 'huella' => self::HUELLA]);
    }

    public static function codigo(int $codigo, string $tipo, string $descripcion): PersonalCodigo
    {
        return PersonalCodigo::create(['codigo' => $codigo, 'tipo' => $tipo, 'descripcion' => $descripcion, 'huella' => self::HUELLA]);
    }

    public static function familiar(array $datos = []): PersonalFamiliar
    {
        return PersonalFamiliar::create($datos + ['situacion' => 'P', 'legajo' => 984, 'codigo' => 302, 'documento' => '50111222', 'nombre' => 'GOMEZ LUZ', 'huella' => self::HUELLA]);
    }

    /** @param  class-string<Model>  $modelo */
    public static function fila(string $modelo, array $datos): void
    {
        $modelo::create($datos + ['huella' => self::HUELLA]);
    }

    public static function usuario(string ...$permisos): User
    {
        $user = User::factory()->create();
        foreach ($permisos as $permiso) {
            Permiso::create(['user_id' => $user->id, 'nombre' => $permiso]);
        }

        return $user;
    }
}
