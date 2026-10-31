<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones anteriores de una resolución: antes de cada modificación (datos o documento) se guarda una copia
 * completa de cómo estaba, para que quede constancia de lo que se corrigió tras un rechazo. Misma base que
 * 'resoluciones'; los usuarios viven en mysql_admin: sin FK, como en 'resolucion_pases'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resolucion_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resolucion_id')->constrained('resoluciones');
            $table->unsignedInteger('version'); // 1, 2, 3… por resolución
            $table->unsignedBigInteger('user_id')->nullable(); // quien hizo el cambio que reemplazó esta versión
            $table->unsignedBigInteger('resolucion_pase_id')->nullable(); // el rechazo que motivó la corrección
            $table->string('tipo')->nullable();
            $table->string('numero_exp')->nullable();
            $table->string('numero_resolucion', 50)->nullable();
            $table->date('fecha')->nullable();
            $table->string('cod_barrio', 20)->nullable();
            $table->string('cod_casa', 20)->nullable();
            $table->string('barrio')->nullable();
            $table->longText('plantilla')->nullable();
            $table->longText('documento_html')->nullable();
            $table->json('datos')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['resolucion_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resolucion_versiones');
    }
};
