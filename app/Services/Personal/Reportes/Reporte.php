<?php

namespace App\Services\Personal\Reportes;

/** Definición de un reporte: solo datos. El Motor sabe correr cualquiera. */
final readonly class Reporte
{
    /**
     * @param  string  $fuente  personal | pasivos | novedades | familiares | oficinas | codigos | tipos_inasistencia
     * @param  list<string>  $filtros  claves de Filtros::DEFINICIONES
     * @param  list<string>  $columnas  las que se muestran si no se eligen otras (Columnas::para)
     * @param  non-empty-array<string, string>  $ordenes  clave => etiqueta; el primero es el inicial
     * @param  array<string, string>  $agrupaciones
     * @param  array<string, string>  $fijos  filtros que no se pueden cambiar
     */
    public function __construct(
        public string $clave,
        public string $categoria,
        public string $titulo,
        public string $descripcion,
        public string $fuente,
        public array $filtros,
        public array $columnas,
        public array $ordenes,
        public array $agrupaciones = [],
        public array $fijos = [],
    ) {}
}
