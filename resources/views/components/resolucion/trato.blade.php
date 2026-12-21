{{--
    Una frase que cambia según el titular: con cotitular va en plural ("los Señores"); si no, depende de si es
    Señor o Señora (datos.trato_titular, por defecto Señora). Con 'selector', en el editor se elige ahí mismo
    entre las dos formas; sin él, solo muestra la frase que corresponde (se cambia en el selector del documento).
--}}
@aware(['editable' => false, 'datos' => []])
@props(['plural', 'masculino', 'femenino', 'selector' => false])
@php
    $conCotitular = trim((string) ($datos['nombre_cotitular'] ?? '')) !== '';
    $texto = $conCotitular ? $plural : (($datos['trato_titular'] ?? '') === 'Señor' ? $masculino : $femenino);
@endphp
@if ($editable && $selector)
    <select x-model="$wire.datos['trato_titular']" x-init="if (! $wire.datos['trato_titular']) $wire.datos['trato_titular'] = 'Señora'"
        x-show="! $wire.datos['nombre_cotitular']" @if ($conCotitular) style="display: none" @endif
        data-campo="trato_titular" aria-label="Señor o Señora" class="campo-plantilla campo-opcion">
        <option value="Señora">{{ $femenino }}</option>
        <option value="Señor">{{ $masculino }}</option>
    </select><span x-show="$wire.datos['nombre_cotitular']" @unless ($conCotitular) style="display: none" @endunless>{{ $plural }}</span>@elseif ($editable)<span x-text="$wire.datos['nombre_cotitular'] ? @js($plural) : ($wire.datos['trato_titular'] === 'Señor' ? @js($masculino) : @js($femenino))">{{ $texto }}</span>@else{{ $texto }}@endif
