<?php

namespace App\Services\Personal\Sco;

use Closure;

/** Una tabla personal_* y cómo se arma desde el SCO (ver TablasSco). */
final readonly class TablaSco
{
    /**
     * @param  list<string>  $origenes  tablas del SCO que la llenan
     * @param  list<string>  $clave  columnas que identifican una fila (índice único)
     * @param  Closure(array<string, string>, string, array{empleados: array<string, true>, codigos: array<int, true>}): array{datos: ?array<string, mixed>, motivo: ?string, avisos: list<string>}  $convertir
     *                                                                                                                                                                                                           recibe la fila, la tabla de origen y las claves ya leídas; 'datos' es null si la fila se rechaza por 'motivo'
     */
    public function __construct(
        public string $destino,
        public array $origenes,
        public array $clave,
        public Closure $convertir,
    ) {}
}
