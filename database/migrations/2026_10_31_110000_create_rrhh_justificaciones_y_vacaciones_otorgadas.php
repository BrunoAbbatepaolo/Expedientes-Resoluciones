<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cargas propias de SiRex en RRHH (no se escribe en el sistema viejo). Van detrás de SIREX_RRHH_JUSTIFICACIONES:
 * - rrhh_justificaciones: el empleado justifica una falta calculada; RRHH la aprueba (presente) o la rechaza.
 * - rrhh_vacaciones_otorgadas: días de vacaciones que una resolución otorga a un contratado (no tienen por antigüedad).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_admin')->create('rrhh_justificaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empleado_id'); // empleados de mitiv (sin FK: otra base)
            $table->date('fecha');
            $table->text('motivo');
            $table->string('estado', 20)->default('pendiente'); // pendiente | aprobada | rechazada
            $table->unsignedBigInteger('user_id'); // quien la pidió
            $table->unsignedBigInteger('resuelta_por_user_id')->nullable();
            $table->dateTime('resuelta_at')->nullable();
            $table->text('respuesta')->nullable(); // motivo del rechazo o nota de RRHH
            $table->timestamps();

            $table->unique(['empleado_id', 'fecha']);
            $table->index('estado');
        });

        Schema::connection('mysql_admin')->create('rrhh_vacaciones_otorgadas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empleado_id');
            $table->unsignedSmallInteger('periodo'); // período de vacaciones (como en el sistema viejo)
            $table->unsignedSmallInteger('dias'); // días hábiles
            $table->string('resolucion', 100);
            $table->string('observacion')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->index(['empleado_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_admin')->dropIfExists('rrhh_vacaciones_otorgadas');
        Schema::connection('mysql_admin')->dropIfExists('rrhh_justificaciones');
    }
};
