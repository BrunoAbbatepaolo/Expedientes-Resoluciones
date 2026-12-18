<?php

namespace App\Services\Resoluciones;

use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Models\ResolucionVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Toda modificación de una resolución pasa por acá: se guarda una copia de cómo estaba (ResolucionVersion) y
 * recién después se aplica el cambio. Mientras otra oficina la tiene (pase enviado o aceptado) no se puede
 * modificar; si la rechazaron, la versión queda vinculada a ese rechazo.
 */
final class Versiones
{
    /** @param \Closure(Resolucion): void $cambio */
    public static function modificar(Resolucion $resolucion, User $usuario, \Closure $cambio): void
    {
        DB::transaction(function () use ($resolucion, $usuario, $cambio) {
            // Mismo bloqueo que CircuitoPases::enviar(): modificar y enviar no se cruzan.
            $actual = Resolucion::query()->lockForUpdate()->findOrFail($resolucion->id);
            if ($actual->paseActivo()) {
                throw new \DomainException('Está enviada a otra oficina: no se puede modificar hasta que la rechacen o se cancele el pase.');
            }

            $ultimoPase = ResolucionPase::query()->where('resolucion_id', $actual->id)->latest('id')->first();

            ResolucionVersion::create([
                'resolucion_id' => $actual->id,
                'version' => (int) ResolucionVersion::query()->where('resolucion_id', $actual->id)->max('version') + 1,
                'user_id' => $usuario->id,
                'resolucion_pase_id' => $ultimoPase?->estado === ResolucionPase::RECHAZADO ? $ultimoPase->id : null,
                ...$actual->only(ResolucionVersion::CAMPOS),
            ]);

            $cambio($resolucion);
        });
    }

    /** ¿Se puede corregir el documento (no solo los datos)? Las de plantilla y las personalizadas con diseño. */
    public static function documentoCorregible(Resolucion $resolucion): bool
    {
        /** @var array{personalizado?: bool}|null $datos */
        $datos = $resolucion->datos;

        return $resolucion->tipo && Documento::existe($resolucion->tipo)
            && ($resolucion->esPlantillaCompleta() || ! empty($datos['personalizado']));
    }
}
