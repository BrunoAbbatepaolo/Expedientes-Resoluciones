{{--
    "DEL BARRIO nombre" o "DEL PLAN “nombre”": el tipo de conjunto se elige (datos.conjunto) y el nombre va en
    datos.nombre_barrio. El plan lleva el nombre entre comillas, el barrio no.
--}}
@aware(['editable' => false, 'datos' => []])
@php
    $esPlan = ($datos['conjunto'] ?? '') === 'PLAN';
@endphp
DEL <x-resolucion.opcion campo="conjunto" :opciones="['BARRIO', 'PLAN']" /> @if ($editable)<span x-show="$wire.datos['conjunto'] === 'PLAN'" @if (! $esPlan) style="display: none" @endif>“</span>@elseif ($esPlan)“@endif<x-resolucion.campo campo="nombre_barrio" placeholder="[NOMBRE DEL BARRIO / PLAN]" mayusculas />@if ($editable)<span x-show="$wire.datos['conjunto'] === 'PLAN'" @if (! $esPlan) style="display: none" @endif>”</span>@elseif ($esPlan)”@endif
