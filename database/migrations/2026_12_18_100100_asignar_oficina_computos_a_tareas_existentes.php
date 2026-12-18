<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tasks') || ! Schema::connection('mysql_admin')->hasTable('oficinas')) {
            return;
        }

        if (Schema::hasColumn('tasks', 'user_id') && Schema::hasColumn('tasks', 'created_by')) {
            DB::table('tasks')
                ->whereNull('user_id')
                ->whereNotNull('created_by')
                ->update(['user_id' => DB::raw('created_by')]);
        }

        if (! Schema::hasColumn('tasks', 'oficina_id')) {
            return;
        }

        $computosId = DB::connection('mysql_admin')
            ->table('oficinas')
            ->get(['id', 'nombre'])
            ->filter(fn (object $o) => str_contains(Str::ascii(mb_strtolower((string) $o->nombre)), 'computos'))
            ->sortBy(fn (object $o) => [mb_strlen((string) $o->nombre), (int) $o->id])
            ->first()?->id;

        if ($computosId !== null) {
            DB::table('tasks')
                ->whereNull('oficina_id')
                ->update(['oficina_id' => (int) $computosId]);
        }
    }

    public function down(): void
    {
        // Asignación de datos históricos: no se revierte para no ocultar tareas reales.
    }
};
