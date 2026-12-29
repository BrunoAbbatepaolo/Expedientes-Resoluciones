{{-- De cuándo son los datos del SCO: va en todas las pantallas de Personal (haberes). --}}
@php($importacion = \App\Models\PersonalImportacion::ultima())

<p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
    @if ($importacion)
        Datos del SCO al {{ $importacion->fecha_datos->format('d/m/Y') }} ({{ $importacion->servidor }})
    @else
        Todavía no se importaron datos del SCO
    @endif
</p>
