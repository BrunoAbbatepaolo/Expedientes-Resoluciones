{{-- Pestañas que cambian una propiedad de la pantalla. --}}
@props(['opciones', 'activa', 'propiedad', 'etiqueta'])

<nav class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="{{ $etiqueta }}">
    @foreach ($opciones as $clave => $texto)
        <button type="button" wire:key="{{ $propiedad }}-{{ $clave }}" wire:click="$set('{{ $propiedad }}', '{{ $clave }}')"
            @if ($activa === $clave) aria-current="page" @endif
            class="shrink-0 rounded-lg px-3 py-1.5 text-sm transition {{ $activa === $clave ? 'bg-ipv-blue font-semibold text-white' : 'text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5' }}">
            {{ $texto }}
        </button>
    @endforeach
</nav>
