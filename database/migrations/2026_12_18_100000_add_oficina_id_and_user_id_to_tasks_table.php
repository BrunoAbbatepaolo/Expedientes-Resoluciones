<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'oficina_id')) {
                $table->unsignedBigInteger('oficina_id')->nullable()->index()->after('id');
            }
            if (! Schema::hasColumn('tasks', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->index()->after('created_by');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $columnas = array_values(array_filter(['oficina_id', 'user_id'], fn (string $c) => Schema::hasColumn('tasks', $c)));
            if ($columnas !== []) {
                $table->dropColumn($columnas);
            }
        });
    }
};
