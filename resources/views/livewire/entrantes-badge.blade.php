<span wire:poll.30s @class(['sirex-grupo-aviso' => $variante === 'grupo']) @if ($variante === 'grupo' && $count > 0) x-show="! open" @endif>
    @if ($count > 0)
        @if ($variante === 'grupo')
            {{-- En el ítem del menú: solo con el grupo plegado (open es del x-data del grupo); en la barra de íconos es un punto. --}}
            <span class="sirex-grupo-contador" title="{{ $count }} sin recibir">{{ $count }}</span>
        @else
            <span
                class="inline-flex min-w-[19px] h-[19px] items-center justify-center rounded-full bg-ipv-gold px-1.5 text-[11px] font-extrabold text-ipv-gold-ink dark:text-ipv-gold-ink-dark animate-[sirex-badge-pop_0.4s_ease-out]">
                {{ $count }}
            </span>
        @endif
    @endif
</span>
