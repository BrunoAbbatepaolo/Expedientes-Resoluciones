<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-oficina: un usuario puede pertenecer a varias oficinas (una fila 'oficina_asignada' por oficina; la más vieja
 * es la principal) y tener permisos distintos en cada una (fila con oficina_id = esa oficina; null = en todas).
 *
 * Antes permiso() ignoraba oficina_id: toda fila valía para el usuario. Para no quitarle acceso a nadie, las filas de
 * permisos con una oficina cargada pasan a null (valen en todas), y si el usuario no tenía oficina asignada se le crea
 * la membresía con esa oficina. El índice único pasa de (user_id, nombre) a (user_id, nombre, oficina_id).
 */
return new class extends Migration
{
    private string $conn = 'mysql_admin';

    public function up(): void
    {
        $db = DB::connection($this->conn);

        $db->transaction(function () use ($db) {
            $conOficina = $db->table('permisos')->where('nombre', '<>', 'oficina_asignada')->whereNotNull('oficina_id')
                ->orderBy('id')->get(['user_id', 'oficina_id']);
            $conMembresia = $db->table('permisos')->where('nombre', 'oficina_asignada')->pluck('user_id')->flip();

            foreach ($conOficina->unique('user_id') as $fila) {
                if (! isset($conMembresia[$fila->user_id])) {
                    $db->table('permisos')->insert([
                        'user_id' => $fila->user_id, 'nombre' => 'oficina_asignada', 'oficina_id' => $fila->oficina_id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            $db->table('permisos')->where('nombre', '<>', 'oficina_asignada')->whereNotNull('oficina_id')->update(['oficina_id' => null]);
        });

        $schema = Schema::connection($this->conn);
        if ($schema->hasIndex('permisos', 'permisos_user_nombre_unique')) {
            $schema->table('permisos', fn (Blueprint $t) => $t->dropUnique('permisos_user_nombre_unique'));
        }
        if (! $schema->hasIndex('permisos', 'permisos_user_nombre_oficina_unique')) {
            $schema->table('permisos', fn (Blueprint $t) => $t->unique(['user_id', 'nombre', 'oficina_id'], 'permisos_user_nombre_oficina_unique'));
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->conn);

        // Vuelve a una fila por (usuario, permiso): queda la más vieja (la oficina principal / el permiso general).
        $db->table('permisos')->orderBy('id')->get(['id', 'user_id', 'nombre'])
            ->groupBy(fn ($p) => $p->user_id.'|'.$p->nombre)
            ->each(function ($filas) use ($db) {
                $sobran = $filas->slice(1)->pluck('id')->all();
                if ($sobran !== []) {
                    $db->table('permisos')->whereIn('id', $sobran)->delete();
                }
            });

        $schema = Schema::connection($this->conn);
        if ($schema->hasIndex('permisos', 'permisos_user_nombre_oficina_unique')) {
            $schema->table('permisos', fn (Blueprint $t) => $t->dropUnique('permisos_user_nombre_oficina_unique'));
        }
        if (! $schema->hasIndex('permisos', 'permisos_user_nombre_unique')) {
            $schema->table('permisos', fn (Blueprint $t) => $t->unique(['user_id', 'nombre'], 'permisos_user_nombre_unique'));
        }
    }
};
