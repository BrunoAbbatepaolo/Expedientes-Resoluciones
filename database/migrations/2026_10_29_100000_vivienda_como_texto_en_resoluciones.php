<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La vivienda pasa a texto: cod_barrio (manzana) y cod_casa (lote) eran integer y se perdían las manzanas y
     * lotes con letra ("B", "6A"); el nombre del barrio no tenía columna. Se completan desde los datos guardados
     * de la "Plantilla completa" (datos.campos.manzana / lote / nombre_barrio) para que la lista, la búsqueda y
     * el CSV los muestren.
     */
    public function up(): void
    {
        Schema::table('resoluciones', function (Blueprint $table) {
            $table->string('cod_barrio', 20)->nullable()->change();
            $table->string('cod_casa', 20)->nullable()->change();
            $table->string('barrio')->nullable()->after('cod_casa');
        });

        // Sin el modelo: no dispara la auditoría ni toca updated_at.
        DB::table('resoluciones')->whereNotNull('datos')->orderBy('id')->each(function ($fila) {
            $campos = json_decode((string) $fila->datos, true)['campos'] ?? null;
            if (! is_array($campos)) {
                return;
            }

            $texto = fn ($valor) => is_scalar($valor) && trim((string) $valor) !== '' ? trim((string) $valor) : null;
            $cambios = array_filter([
                'cod_barrio' => $fila->cod_barrio === null ? $texto($campos['manzana'] ?? null) : null,
                'cod_casa' => $fila->cod_casa === null ? $texto($campos['lote'] ?? null) : null,
                'barrio' => $texto($campos['nombre_barrio'] ?? null),
            ], fn ($v) => $v !== null);

            if ($cambios !== []) {
                DB::table('resoluciones')->where('id', $fila->id)->update($cambios);
            }
        });
    }

    public function down(): void
    {
        // Lo que no es número no entra en integer: se pierde (como antes de esta migración).
        DB::table('resoluciones')->where(fn ($q) => $q->whereNotNull('cod_barrio')->orWhereNotNull('cod_casa'))->orderBy('id')
            ->each(function ($fila) {
                $numero = fn ($valor) => ctype_digit((string) $valor) ? $valor : null;
                DB::table('resoluciones')->where('id', $fila->id)
                    ->update(['cod_barrio' => $numero($fila->cod_barrio), 'cod_casa' => $numero($fila->cod_casa)]);
            });

        Schema::table('resoluciones', function (Blueprint $table) {
            $table->dropColumn('barrio');
            $table->integer('cod_barrio')->nullable()->change();
            $table->integer('cod_casa')->nullable()->change();
        });
    }
};
