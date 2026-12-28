<?php

namespace App\Enums;

/** Modo del módulo Personal (datos del SCO, docs/spec-personal-sco.md): SIREX_PERSONAL_MODO. */
enum ModoPersonal: string
{
    case Apagado = 'apagado';
    /** Solo lectura: los datos entran por personal:importar. */
    case Consulta = 'consulta';
    /** Personal carga en SiRex: ya no se importa. */
    case Carga = 'carga';

    public static function actual(): self
    {
        return self::tryFrom((string) config('sirex.personal_modo')) ?? self::Apagado;
    }

    public function visible(): bool
    {
        return $this !== self::Apagado;
    }
}
