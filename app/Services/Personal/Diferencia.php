<?php

namespace App\Services\Personal;

use App\Models\PersonalRevision;

/** Un dato que no coincide entre el SCO y mitiv. */
final readonly class Diferencia
{
    public function __construct(
        /** Identifica la diferencia entre importaciones: P-984-activo:ingreso o mitiv-55:solo_mitiv. */
        public string $clave,
        public string $campo,
        public string $situacion,
        public int $legajo,
        public string $nombre,
        public ?string $valorSco,
        public ?string $valorMitiv,
        public ?int $mitivEmpleadoId,
        /** Solo si se revisó con estos mismos valores. */
        public ?PersonalRevision $revision,
    ) {}

    /** Identifica los dos valores mostrados: al revisar se comprueba que sigan siendo los mismos. */
    public function huella(): string
    {
        return md5(json_encode([$this->valorSco, $this->valorMitiv], JSON_THROW_ON_ERROR));
    }
}
