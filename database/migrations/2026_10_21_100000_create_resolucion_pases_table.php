<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pases de resoluciones entre oficinas (docs/plan-pases-resoluciones-expedientes.md). Va en la misma base que
 * 'resoluciones' (FK real y una sola transacción); oficinas y usuarios viven en mysql_admin: sin FK, como en 'pases'.
 * La tabla 'pases' (expedientes, con el historial importado de mitiv) no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resolucion_pases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resolucion_id')->constrained('resoluciones');
            $table->unsignedBigInteger('oficina_origen_id');
            $table->unsignedBigInteger('oficina_destino_id');
            $table->unsignedBigInteger('usuario_envia_id');
            $table->unsignedBigInteger('usuario_recibe_id')->nullable(); // quien acepta o rechaza
            $table->string('motivo', 30); // cumplimiento | conocimiento
            $table->text('observacion')->nullable(); // de quien envía
            $table->text('observacion_recepcion')->nullable(); // motivo del rechazo o nota al aceptar
            $table->string('estado', 20)->default('enviado'); // enviado | aceptado | rechazado | cancelado
            $table->dateTime('fecha_envio');
            $table->dateTime('fecha_recepcion')->nullable();
            // Pendientes de la oficina destino: aceptado y sin finalizar. Para derivarlo a un empleado más adelante.
            $table->unsignedBigInteger('asignado_a_user_id')->nullable();
            $table->dateTime('finalizado_at')->nullable();
            $table->unsignedBigInteger('finalizado_por_user_id')->nullable();
            $table->timestamps();

            $table->index(['oficina_destino_id', 'estado']);
            $table->index(['oficina_origen_id', 'estado']);
            $table->index(['resolucion_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resolucion_pases');
    }
};
