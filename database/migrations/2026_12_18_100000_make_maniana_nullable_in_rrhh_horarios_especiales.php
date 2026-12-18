<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_admin')->table('rrhh_horarios_especiales', function (Blueprint $table) {
            $table->time('desde_maniana')->nullable()->change();
            $table->time('hasta_maniana')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_admin')->table('rrhh_horarios_especiales', function (Blueprint $table) {
            $table->time('desde_maniana')->nullable(false)->change();
            $table->time('hasta_maniana')->nullable(false)->change();
        });
    }
};
