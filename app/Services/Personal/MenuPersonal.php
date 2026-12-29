<?php

namespace App\Services\Personal;

use App\Enums\ModoPersonal;
use App\Models\User;

/** Ítems del grupo Personal (haberes) del menú lateral. Con el módulo apagado no hay ninguno. */
class MenuPersonal
{
    /** @return list<array{ruta: string, etiqueta: string}> */
    public static function para(User $user): array
    {
        if (! ModoPersonal::actual()->visible() || ! $user->permiso('personal_ver')) {
            return [];
        }

        return [
            ['ruta' => 'personal.legajos', 'etiqueta' => 'Legajos'],
            ['ruta' => 'personal.novedades', 'etiqueta' => 'Novedades'],
            ['ruta' => 'personal.tablas', 'etiqueta' => 'Tablas'],
            ['ruta' => 'personal.reportes', 'etiqueta' => 'Reportes'],
            ['ruta' => 'personal.diferencias', 'etiqueta' => 'Diferencias SCO / mitiv'],
        ];
    }
}
