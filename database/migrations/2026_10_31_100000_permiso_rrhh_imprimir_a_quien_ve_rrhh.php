<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los reportes de RRHH pasan a pedir "Imprimir y reportes" (rrhh_imprimir). Para que nadie pierda lo que ya
 * usaba, quien hoy ve RRHH recibe ese permiso. "Editar" (rrhh_editar) es nuevo y se asigna a mano.
 */
return new class extends Migration
{
    protected $connection = 'mysql_admin';

    public function up(): void
    {
        $db = DB::connection('mysql_admin');
        $yaTienen = $db->table('permisos')->where('nombre', 'rrhh_imprimir')->pluck('user_id')->all();

        $db->table('permisos')->where('nombre', 'rrhh_ver')->whereNotIn('user_id', $yaTienen ?: [0])
            ->get(['user_id', 'oficina_id'])
            ->each(fn ($p) => $db->table('permisos')->insert([
                'user_id' => $p->user_id,
                'nombre' => 'rrhh_imprimir',
                'oficina_id' => $p->oficina_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        DB::connection('mysql_admin')->table('permisos')->whereIn('nombre', ['rrhh_imprimir', 'rrhh_editar'])->delete();
    }
};
