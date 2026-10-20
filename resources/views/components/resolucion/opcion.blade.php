{{--
    Una palabra del texto que se elige de una lista (p. ej. "BARRIO" o "PLAN", "LOTE" o "CASA"). Igual que
    <x-resolucion.campo>: lee y escribe $wire.datos[campo] y, si el dato está vacío, vale 'predeterminado'.
    Fuera del editor sale solo la palabra elegida.
--}}
@aware(['editable' => false, 'datos' => []])
@props(['campo', 'opciones', 'predeterminado' => null])
@php
    $opciones = array_values($opciones);
    $predeterminado ??= $opciones[0];
    $valor = trim((string) ($datos[$campo] ?? ''));
    $valor = in_array($valor, $opciones, true) ? $valor : $predeterminado;
    $modelo = "\$wire.datos['{$campo}']";
@endphp
@if ($editable)
    <select x-model="{{ $modelo }}" x-init="if (! {{ $modelo }}) {{ $modelo }} = @js($predeterminado)"
        data-campo="{{ $campo }}" aria-label="{{ implode(' o ', $opciones) }}"
        {{ $attributes->class(['campo-plantilla campo-opcion']) }}>
        @foreach ($opciones as $opcion)
            <option value="{{ $opcion }}">{{ $opcion }}</option>
        @endforeach
    </select>@else{{ $valor }}@endif
