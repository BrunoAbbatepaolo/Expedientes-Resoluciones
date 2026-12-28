<?php

namespace App\Services\Personal;

use App\Enums\NivelDatoRrhh;
use App\Models\Mitiv\Empleado;
use App\Models\PersonalEmpleado;
use App\Services\Personal\Sco\ValorSco;
use Illuminate\Support\Facades\DB;

/**
 * Une cada legajo del SCO con su empleado de mitiv solo si coinciden documento y legajo. Lo demás no se adivina:
 * queda sin vínculo y aparece en Diferencias.
 */
class VinculadorMitiv
{
    /** @return array{vinculados: int, sin_vinculo: int} */
    public function vincular(): array
    {
        $porClave = [];
        foreach (Empleado::query()->conNivel(NivelDatoRrhh::Personal)->toBase()->get() as $e) {
            $clave = self::clave($e->numero_documento, $e->legajo);
            if ($clave !== null) {
                $porClave[$clave][] = (int) $e->id;
            }
        }

        return DB::connection('mysql_admin')->transaction(function () use ($porClave) {
            $vinculados = 0;
            $legajos = PersonalEmpleado::query()->get(['id', 'legajo', 'documento', 'mitiv_empleado_id']);
            foreach ($legajos as $legajo) {
                $clave = self::clave($legajo->documento, $legajo->legajo);
                $ids = $clave === null ? [] : ($porClave[$clave] ?? []);
                $id = count($ids) === 1 ? $ids[0] : null;
                $vinculados += $id === null ? 0 : 1;
                if ($legajo->mitiv_empleado_id !== $id) {
                    $legajo->update(['mitiv_empleado_id' => $id]);
                }
            }

            return ['vinculados' => $vinculados, 'sin_vinculo' => $legajos->count() - $vinculados];
        });
    }

    private static function clave(int|string|null $documento, int|string|null $legajo): ?string
    {
        $documento = ltrim((string) ValorSco::digitos((string) $documento), '0');
        $legajo = (int) $legajo;

        return $documento === '' || $legajo === 0 ? null : "$documento|$legajo";
    }
}
