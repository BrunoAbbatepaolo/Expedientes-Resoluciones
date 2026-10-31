<?php

namespace App\Services\Rrhh;

use App\Models\Mitiv\Empleado;
use App\Models\RrhhVacacionOtorgada;
use Illuminate\Validation\ValidationException;

/**
 * Días de vacaciones que una resolución otorga a un contratado (locación de obra o de servicios): no les
 * corresponden por antigüedad. Los carga RRHH con permiso de editar; van detrás de SIREX_RRHH_JUSTIFICACIONES.
 */
final class VacacionesContratados
{
    public static function esContratado(int $empleadoId): bool
    {
        $situacion = Empleado::whereKey($empleadoId)->value('situacion_laboral_id');

        return in_array((int) $situacion, (array) config('sirex.rrhh_situaciones_contratado'), true);
    }

    public static function puedeCargar(Alcance $alcance): bool
    {
        return Justificaciones::habilitado() && $alcance->rrhh && $alcance->editar;
    }

    /** @param  array{periodo?: mixed, dias?: mixed, resolucion?: mixed, observacion?: mixed}  $datos */
    public function otorgar(Alcance $alcance, int $empleadoId, array $datos): RrhhVacacionOtorgada
    {
        abort_unless(self::puedeCargar($alcance), 403);
        abort_unless(self::esContratado($empleadoId), 422, 'Solo se otorgan días a contratados.');

        $periodo = (int) ($datos['periodo'] ?? 0);
        $dias = (int) ($datos['dias'] ?? 0);
        $resolucion = trim((string) ($datos['resolucion'] ?? ''));
        $errores = array_filter([
            'periodo' => $periodo < 2000 || $periodo > 2100 ? 'Elegí el período.' : null,
            'dias' => $dias < 1 || $dias > 60 ? 'Los días tienen que ser entre 1 y 60.' : null,
            'resolucion' => $resolucion === '' ? 'Indicá la resolución que los otorga.' : null,
        ]);
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return RrhhVacacionOtorgada::create([
            'empleado_id' => $empleadoId,
            'periodo' => $periodo,
            'dias' => $dias,
            'resolucion' => mb_substr($resolucion, 0, 100),
            'observacion' => trim((string) ($datos['observacion'] ?? '')) ?: null,
            'user_id' => $alcance->userId,
        ]);
    }

    public function quitar(Alcance $alcance, int $empleadoId, int $id): void
    {
        abort_unless(self::puedeCargar($alcance), 403);

        RrhhVacacionOtorgada::where('empleado_id', $empleadoId)->findOrFail($id)->delete();
    }
}
