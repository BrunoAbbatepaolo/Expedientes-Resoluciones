{{-- Sugerencia del siguiente número de resolución del año (las notas no llevan número). Un clic lo pone en el documento. --}}
@if (! \App\Services\Resoluciones\Tipos::esNota($tipo) && $this->puedeNumerar)
    <button type="button" x-cloak x-show="! String($wire.datos.num_res ?? '').trim()" x-on:click="$wire.datos.num_res = @js($this->numeroSugerido)"
        title="Siguiente número de resolución del año"
        class="inline-flex items-center gap-1.5 rounded-full border border-ipv-blue/25 px-3 py-1 text-sm font-medium text-ipv-blue hover:bg-ipv-blue/[0.06] dark:border-white/20 dark:text-ipv-blue-light">
        N° siguiente: <span class="font-mono font-semibold">{{ $this->numeroSugerido }}</span> <span class="underline">Usar</span>
    </button>
@endif
