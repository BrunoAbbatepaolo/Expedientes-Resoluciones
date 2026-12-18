<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * oficinas.numera_resoluciones: la oficina que lleva el correlativo (DESPACHO o SECRETARÍA GENERAL), marcada desde
 * Oficinas. resoluciones.copia_expediente_*: la copia que queda agregada al expediente (no viaja por SiRex).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_admin')->table('oficinas', function (Blueprint $table) {
            $table->boolean('numera_resoluciones')->default(false)->after('mitiv_oficina_id');
        });

        Schema::table('resoluciones', function (Blueprint $table) {
            $table->dateTime('copia_expediente_at')->nullable()->after('documento_html');
            $table->unsignedBigInteger('copia_expediente_user_id')->nullable()->after('copia_expediente_at');
        });
    }

    public function down(): void
    {
        Schema::table('resoluciones', function (Blueprint $table) {
            $table->dropColumn(['copia_expediente_at', 'copia_expediente_user_id']);
        });

        Schema::connection('mysql_admin')->table('oficinas', function (Blueprint $table) {
            $table->dropColumn('numera_resoluciones');
        });
    }
};
