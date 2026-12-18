<?php

namespace App\Services\Resoluciones;

use App\Models\Oficina;
use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Circuito de una resolución entre oficinas (docs/plan-pases-resoluciones-expedientes.md): la oficina que la creó
 * (y la numeró) la envía a una sola oficina destino; el destino la acepta (pasa a sus Pendientes) o la rechaza con
 * motivo (vuelve a la oficina de origen, que puede reenviarla). Todas las reglas están acá; las pantallas solo
 * muestran los botones. Los errores para la persona salen como \DomainException.
 */
final class CircuitoPases
{
    public function enviar(Resolucion $resolucion, int $oficinaDestinoId, string $motivo, ?string $observacion, User $usuario): ResolucionPase
    {
        $oficinaId = $this->oficinaDe($usuario);
        if ((int) $resolucion->oficina_id !== $oficinaId) {
            throw new \DomainException('Solo la oficina que creó la resolución la puede enviar.');
        }
        if ($oficinaDestinoId === $oficinaId) {
            throw new \DomainException('Elegí una oficina distinta de la tuya.');
        }
        if (! Oficina::query()->whereKey($oficinaDestinoId)->exists()) {
            throw new \DomainException('La oficina de destino no existe.');
        }
        if (! $resolucion->numero_resolucion && ! Tipos::esNota($resolucion->tipo)) {
            // Sin número solo viaja a una oficina que numera, para que se lo asigne y la devuelva.
            if (Numeracion::puedeNumerar($usuario)) {
                throw new \DomainException('Asignale el número de resolución antes de enviarla.');
            }
            if (! in_array($oficinaDestinoId, Oficina::numeradorasDeResoluciones(), true)) {
                throw new \DomainException('Sin número solo se puede enviar a '.Numeracion::nombresNumeradoras().', para que le asigne el número.');
            }
            $motivo = ResolucionPase::NUMERAR;
        } elseif (! array_key_exists($motivo, ResolucionPase::MOTIVOS)) {
            throw new \DomainException('Elegí el motivo del pase.');
        }

        return DB::transaction(function () use ($resolucion, $oficinaId, $oficinaDestinoId, $motivo, $observacion, $usuario) {
            // Se bloquea la resolución para que dos envíos simultáneos no generen dos pases activos.
            Resolucion::query()->whereKey($resolucion->id)->lockForUpdate()->first();
            if ($resolucion->paseActivo()) {
                throw new \DomainException('Esta resolución ya fue enviada a otra oficina.');
            }

            return ResolucionPase::create([
                'resolucion_id' => $resolucion->id,
                'oficina_origen_id' => $oficinaId,
                'oficina_destino_id' => $oficinaDestinoId,
                'usuario_envia_id' => $usuario->id,
                'motivo' => $motivo,
                'observacion' => $this->texto($observacion),
                'estado' => ResolucionPase::ENVIADO,
                'fecha_envio' => now(),
            ]);
        });
    }

    public function aceptar(ResolucionPase $pase, ?string $nota, User $usuario): void
    {
        $this->recibir($pase, $usuario, ResolucionPase::ACEPTADO, $this->texto($nota));
    }

    public function rechazar(ResolucionPase $pase, ?string $motivo, User $usuario): void
    {
        $motivo = $this->texto($motivo);
        if ($motivo === null || mb_strlen($motivo) < 5) {
            throw new \DomainException('Escribí el motivo del rechazo (al menos 5 letras).');
        }

        $this->recibir($pase, $usuario, ResolucionPase::RECHAZADO, $motivo);
    }

    /** Quien envió puede arrepentirse mientras el destino no lo haya aceptado ni rechazado. */
    public function cancelar(ResolucionPase $pase, User $usuario): void
    {
        $this->bloqueado($pase, function (ResolucionPase $pase) use ($usuario) {
            if ((int) $pase->oficina_origen_id !== $this->oficinaDe($usuario)) {
                throw new \DomainException('Solo la oficina que lo envió puede cancelar el pase.');
            }
            if ($pase->estado !== ResolucionPase::ENVIADO) {
                throw new \DomainException('El pase ya fue recibido: no se puede cancelar.');
            }

            $pase->update(['estado' => ResolucionPase::CANCELADO]);
        });
    }

    /** La oficina destino terminó lo que pedía la resolución: sale de sus Pendientes. */
    public function finalizar(ResolucionPase $pase, User $usuario): void
    {
        $this->bloqueado($pase, function (ResolucionPase $pase) use ($usuario) {
            if ((int) $pase->oficina_destino_id !== $this->oficinaReceptora($usuario)) {
                throw new \DomainException('Solo la oficina que la recibió puede finalizarla.');
            }
            if ($pase->estado !== ResolucionPase::ACEPTADO || $pase->finalizado_at) {
                throw new \DomainException('Esta resolución no está en tus pendientes.');
            }
            if ($pase->motivo === ResolucionPase::NUMERAR) {
                throw new \DomainException('Está esperando número: se cierra al asignárselo.');
            }

            $pase->update(['finalizado_at' => now(), 'finalizado_por_user_id' => $usuario->id]);
        });
    }

    /**
     * La oficina numeradora le asigna el número a una resolución que le mandaron sin número y se la devuelve a la
     * oficina que la creó: solo el número (y el documento regenerado con él), sin tocar el texto. El pase queda
     * finalizado; la resolución vuelve a ser editable y enviable por su dueña. Pide editar en la numeradora.
     */
    public function numerarYDevolver(ResolucionPase $pase, string $numero, User $usuario): void
    {
        $numero = trim($numero);
        $oficinaId = $this->oficinaDe($usuario);
        if ((int) $pase->oficina_destino_id !== $oficinaId || ! Numeracion::puedeNumerar($usuario)) {
            throw new \DomainException('Solo la oficina que numera, a la que se la enviaron, le puede asignar el número.');
        }
        if ($pase->motivo !== ResolucionPase::NUMERAR || ! $pase->enCurso()) {
            throw new \DomainException('Esta resolución no está esperando número.');
        }

        /** @var Resolucion|null $resolucion */
        $resolucion = $pase->resolucion;
        if (! $resolucion) {
            throw new \DomainException('La resolución fue eliminada.');
        }
        if ($resolucion->numero_resolucion) {
            throw new \DomainException('La resolución ya tiene número.');
        }
        if ($error = Numeracion::error($numero, $usuario, $resolucion->id, $resolucion->fecha ? substr((string) $resolucion->fecha, 0, 10) : null)) {
            throw new \DomainException($error);
        }

        Numeracion::reservar($numero, $resolucion->id, null, fn () => DB::transaction(function () use ($pase, $resolucion, $numero, $usuario) {
            $this->bloqueado($pase, function (ResolucionPase $pase) use ($usuario) {
                if ($pase->motivo !== ResolucionPase::NUMERAR || ! $pase->enCurso()) {
                    throw new \DomainException('Esta resolución no está esperando número.');
                }

                $pase->update([
                    'estado' => ResolucionPase::ACEPTADO,
                    'usuario_recibe_id' => $pase->usuario_recibe_id ?? $usuario->id,
                    'fecha_recepcion' => $pase->fecha_recepcion ?? now(),
                    'finalizado_at' => now(),
                    'finalizado_por_user_id' => $usuario->id,
                ]);
            });

            // Con el pase finalizado ya no está "en otra oficina": queda la versión anterior, como todo cambio.
            Versiones::modificar($resolucion, $usuario, function (Resolucion $resolucion) use ($numero) {
                /** @var array{campos?: array<string, mixed>}|null $datos */
                $datos = $resolucion->datos;
                if (is_array($datos) && isset($datos['campos'])) {
                    $datos['campos']['num_res'] = $numero;
                }
                $resolucion->update(['numero_resolucion' => $numero, 'datos' => $datos]);
                $resolucion->regenerarDocumento();
                // Personalizada o PDF subido: el documento no se arma solo; la dueña ve el aviso hasta corregirlo.
                $resolucion->forceFill(['numero_falta_en_texto_at' => $resolucion->esPlantillaCompleta() ? null : now()])->save();
            });
        }));
    }

    /** Recibir y dar por resuelta de una vez (lo que pedía ya se hizo al leerla): las dos cosas o ninguna. */
    public function aceptarYFinalizar(ResolucionPase $pase, User $usuario): void
    {
        DB::transaction(function () use ($pase, $usuario) {
            $this->aceptar($pase, null, $usuario);
            $this->finalizar($pase, $usuario);
        });
    }

    /** La copia que queda en el expediente no viaja por SiRex: solo se marca (o se desmarca). */
    public function marcarCopiaExpediente(Resolucion $resolucion, bool $agregada, User $usuario): void
    {
        if ((int) $resolucion->oficina_id !== $this->oficinaDe($usuario)) {
            throw new \DomainException('Solo la oficina que creó la resolución puede marcar la copia del expediente.');
        }

        $resolucion->forceFill([
            'copia_expediente_at' => $agregada ? now() : null,
            'copia_expediente_user_id' => $agregada ? $usuario->id : null,
        ])->save();
    }

    private function recibir(ResolucionPase $pase, User $usuario, string $estado, ?string $observacion): void
    {
        $this->bloqueado($pase, function (ResolucionPase $pase) use ($usuario, $estado, $observacion) {
            if ((int) $pase->oficina_destino_id !== $this->oficinaReceptora($usuario)) {
                throw new \DomainException('Este pase no es para tu oficina.');
            }
            if ($pase->estado !== ResolucionPase::ENVIADO) {
                throw new \DomainException('Este pase ya fue '.($pase->estado === ResolucionPase::CANCELADO ? 'cancelado' : 'recibido').'.');
            }

            $pase->update([
                'estado' => $estado,
                'usuario_recibe_id' => $usuario->id,
                'fecha_recepcion' => now(),
                'observacion_recepcion' => $observacion,
            ]);
        });
    }

    /** Relee el pase bloqueado dentro de una transacción: dos personas no pueden aceptar y rechazar a la vez. */
    private function bloqueado(ResolucionPase $pase, \Closure $accion): void
    {
        DB::transaction(function () use ($pase, $accion) {
            $accion(ResolucionPase::query()->lockForUpdate()->findOrFail($pase->id));
        });
        $pase->refresh();
    }

    /** Oficina de quien envía, cancela o marca la copia: tiene que poder editar resoluciones. */
    private function oficinaDe(User $usuario): int
    {
        $oficinaId = $usuario->permiso('resolucion_editar') ? $usuario->oficinaIdPara('resolucion_editar') : null;
        if (! $oficinaId) {
            throw new \DomainException('No tenés permiso para mover resoluciones entre oficinas.');
        }

        return $oficinaId;
    }

    /**
     * Oficina de quien recibe (acepta, rechaza o finaliza): alcanza con ver resoluciones, sin editarlas.
     * Queda constancia de quién fue en usuario_recibe_id / finalizado_por_user_id (y en la auditoría del pase).
     */
    public static function oficinaReceptoraDe(?User $usuario): ?int
    {
        return $usuario?->permiso('resolucion_ver') ? $usuario->oficinaIdPara('resolucion_ver') : null;
    }

    private function oficinaReceptora(User $usuario): int
    {
        return self::oficinaReceptoraDe($usuario)
            ?? throw new \DomainException('No tenés permiso para recibir resoluciones.');
    }

    private function texto(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : mb_substr($texto, 0, 1000);
    }
}
