<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * resoluciones.numero_falta_en_texto_at: la numeradora le asignó el número a una resolución cuyo documento no se
 * arma solo (personalizada o PDF subido): la oficina dueña ve el aviso hasta que corrige el texto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resoluciones', function (Blueprint $table) {
            $table->dateTime('numero_falta_en_texto_at')->nullable()->after('copia_expediente_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('resoluciones', function (Blueprint $table) {
            $table->dropColumn('numero_falta_en_texto_at');
        });
    }
};
