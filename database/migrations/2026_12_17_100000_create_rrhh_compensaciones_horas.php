<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faltas de contratados compensadas con horas devueltas (se quedaron después de su horario). Las aprueba RRHH;
 * las horas y la falta son del mismo mes. Tabla de SiRex: el sistema viejo no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_admin')->create('rrhh_compensaciones_horas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empleado_id'); // empleados de mitiv (sin FK: otra base)
            $table->date('fecha'); // día de la falta compensada
            $table->unsignedSmallInteger('minutos'); // horas devueltas que se usaron
            $table->unsignedBigInteger('user_id'); // RRHH que la aprobó
            $table->timestamps();

            $table->unique(['empleado_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_admin')->dropIfExists('rrhh_compensaciones_horas');
    }
};
