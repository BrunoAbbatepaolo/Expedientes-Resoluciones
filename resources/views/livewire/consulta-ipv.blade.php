<div class="space-y-4">
    @if ($desdeOficinas)
        <a href="{{ route('oficinas') }}" wire:navigate.hover
            class="inline-flex items-center gap-1 text-sm font-medium text-ipv-blue hover:underline dark:text-ipv-blue-light">
            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            Volver a Oficinas
        </a>
    @else
        <x-expedientes-tabs activo="ipv" />
    @endif

    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">Expedientes del IPV</h1>
        <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
            Solo consulta, en tiempo real, del sistema de expedientes del IPV (mitiv). Los pases se siguen registrando allá.
        </p>
    </div>

    {{-- Filtros: la búsqueda siempre a la vista; oficina y fechas se pliegan en el celular. --}}
    @php $hayFiltros = $texto !== '' || $oficinaId || $desde !== '' || $hasta !== ''; @endphp
    <div class="sirex-glass-card space-y-3 rounded-[14px] p-3" x-data="{ ver: @js((bool) ($oficinaId || $desde || $hasta)) }">
        <div class="flex gap-2">
            <label class="relative block flex-1">
                <span class="sr-only">Buscar</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-ipv-ink/45 dark:text-ipv-ink-dark/50"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="search" wire:model.live.debounce.400ms="texto"
                    x-init="if (window.matchMedia('(min-width: 640px)').matches) $el.focus()"
                    placeholder="Número (ej. 7780/440-2026), causante o asunto"
                    class="sirex-campo py-2.5 pl-10" />
            </label>
            <button type="button" x-on:click="ver = ! ver" :aria-expanded="ver" aria-controls="filtros-ipv"
                class="sirex-boton sirex-boton-secundario shrink-0 sm:hidden">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4" /></svg>
                Filtros
            </button>
        </div>

        <div id="filtros-ipv" :class="ver ? 'grid' : 'hidden'" class="gap-3 sm:grid sm:grid-cols-2 lg:grid-cols-[1.4fr_2fr_auto] lg:items-end">
            <label class="block">
                <span class="sirex-etiqueta">Oficina donde está</span>
                <select wire:model.live="oficinaId" class="sirex-campo dark:bg-[#141c26]">
                    <option value="">Cualquier oficina</option>
                    @foreach ($oficinas as $ofi)
                        <option value="{{ $ofi->id }}">{{ $ofi->nombre }}</option>
                    @endforeach
                </select>
            </label>

            <fieldset class="min-w-0">
                <legend class="sirex-etiqueta">Iniciado entre</legend>
                <div class="grid grid-cols-2 gap-2">
                    <input type="date" wire:model.live="desde" aria-label="Iniciado desde" class="sirex-campo" />
                    <input type="date" wire:model.live="hasta" aria-label="Iniciado hasta" class="sirex-campo" />
                </div>
                @if ($desde !== '' && $hasta !== '' && $desde > $hasta)
                    <p class="sirex-error">La fecha "desde" es posterior a "hasta": no va a haber resultados.</p>
                @endif
            </fieldset>

            <button type="button" wire:click="limpiar" @disabled(! $hayFiltros)
                class="sirex-boton sirex-boton-secundario sm:col-span-2 lg:col-span-1">
                Limpiar filtros
            </button>
        </div>
    </div>

    @if ($error)
        <div class="rounded-lg border border-ipv-magenta/30 bg-ipv-magenta/10 px-4 py-3 text-sm text-ipv-magenta dark:text-ipv-magenta-light">
            No se pudo consultar el sistema de expedientes del IPV. Probá de nuevo en unos minutos.
        </div>
    @else
        <div class="flex items-center justify-between text-sm text-ipv-ink/65 dark:text-ipv-ink-dark/65">
            <span>{{ number_format($expedientes->total(), 0, ',', '.') }} expedientes</span>
            <span wire:loading.delay class="flex items-center gap-1.5">
                <span class="size-1.5 animate-pulse rounded-full bg-ipv-blue"></span> Buscando…
            </span>
        </div>

        {{-- Mientras busca se muestra el skeleton en lugar de resultados viejos. --}}
        {{-- class+remove en vez de wire:loading.delay.block: Livewire solo oculta de entrada
             las variantes simples de wire:loading. --}}
        <x-skeleton.tabla class="hidden" wire:loading.delay.class.remove="hidden" :filas="8" :columnas="5" />

        {{-- Celular: una tarjeta por expediente (número, dónde está y hace cuánto, sin deslizar de costado). --}}
        <ul wire:loading.delay.remove class="sirex-glass-card divide-y divide-ipv-blue/10 overflow-hidden rounded-[14px] sm:hidden dark:divide-white/10">
            @forelse ($expedientes as $exp)
                <li wire:key="ipv-m-{{ $exp->id }}">
                    <a href="{{ route('expedientes.ipv.ficha', $exp->id) }}" wire:navigate.hover class="block space-y-1 px-4 py-3 active:bg-ipv-blue/[0.06]">
                        <span class="flex items-center justify-between gap-2">
                            <span class="font-mono text-sm font-semibold text-ipv-blue dark:text-ipv-blue-light">{{ $exp->numero }}</span>
                            <x-dias-badge :dias="$exp->dias_en_ubicacion" />
                        </span>
                        <span class="block truncate text-sm font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $exp->causante }}</span>
                        <span class="block text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70">Está en {{ $exp->ubicacion ?? 'sin pases' }}</span>
                    </a>
                </li>
            @empty
                <li>
                    <x-vacio icono="buscar">
                        <p class="font-medium text-ipv-ink/70 dark:text-ipv-ink-dark/70">No hay expedientes con esos filtros.</p>
                        <p class="mt-1 text-xs">Probá con el número completo o parte del nombre del causante.</p>
                    </x-vacio>
                </li>
            @endforelse
        </ul>

        <div wire:loading.delay.remove class="sirex-glass-card hidden overflow-x-auto rounded-[14px] sm:block">
            <table class="w-full">
                <thead>
                    <tr class="text-left text-xs font-semibold text-ipv-ink/65 dark:text-ipv-ink-dark/65">
                        <th class="px-4 py-2.5">Número</th>
                        <th class="px-4 py-2.5">Causante / asunto</th>
                        <th class="hidden px-4 py-2.5 xl:table-cell">Iniciado</th>
                        <th class="px-4 py-2.5">Está en</th>
                        <th class="px-4 py-2.5 text-right">Hace</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ipv-blue/10 dark:divide-white/10">
                    @forelse ($expedientes as $exp)
                        <tr wire:key="ipv-{{ $exp->id }}"
                            class="group cursor-pointer transition-colors duration-150 hover:bg-ipv-blue/[0.04] dark:hover:bg-white/[0.04]"
                            onclick="Livewire.navigate('{{ route('expedientes.ipv.ficha', $exp->id) }}')">
                            <td class="whitespace-nowrap px-4 py-3">
                                <a href="{{ route('expedientes.ipv.ficha', $exp->id) }}" wire:navigate.hover
                                    class="font-mono text-sm font-semibold text-ipv-blue group-hover:underline dark:text-ipv-blue-light">
                                    {{ $exp->numero }}
                                </a>
                            </td>
                            <td class="max-w-[320px] px-4 py-3">
                                <div class="truncate text-sm font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $exp->causante }}</div>
                                <div class="truncate text-xs text-ipv-ink/65 dark:text-ipv-ink-dark/65">{{ $exp->tipo_asunto ?? $exp->asunto }}</div>
                            </td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70 xl:table-cell">
                                {{ $exp->fecha ? \Carbon\Carbon::parse($exp->fecha)->format('d/m/Y') : '—' }}
                            </td>
                            <td class="max-w-[220px] px-4 py-3 text-sm leading-snug text-ipv-ink/80 dark:text-ipv-ink-dark/80">{{ $exp->ubicacion ?? 'Sin pases' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <x-dias-badge :dias="$exp->dias_en_ubicacion" />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-vacio icono="buscar">
                                    <p class="font-medium text-ipv-ink/70 dark:text-ipv-ink-dark/70">No hay expedientes con esos filtros.</p>
                                    <p class="mt-1 text-xs">Probá con el número completo o parte del nombre del causante.</p>
                                </x-vacio>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>{{ $expedientes->links() }}</div>
    @endif
</div>
