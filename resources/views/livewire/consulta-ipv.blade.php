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

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">Expedientes del IPV</h1>
            <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                Solo consulta, en tiempo real, del sistema de expedientes del IPV (mitiv). Los pases se siguen registrando allá.
            </p>
        </div>
        @if ($puedeImprimirPases && ! $error)
            <button type="button" x-data x-on:click="$dispatch('abrir-imprimir-pases')" class="sirex-boton sirex-boton-secundario">
                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" /></svg>
                Imprimir pases
            </button>
        @endif
    </div>

    {{-- Imprimir pases: misma planilla que mitiv (pases emitidos por una oficina), con rango de fecha y hora. --}}
    @if ($puedeImprimirPases && ! $error)
        <div wire:ignore x-data="{ abierto: false, desde: @js(now()->toDateString()), hasta: @js(now()->toDateString()), horaDesde: '00:00', horaHasta: '23:59',
                get error() {
                    if (! this.desde || ! this.hasta) return 'Elegí las dos fechas.';
                    if (this.desde + ' ' + (this.horaDesde || '00:00') > this.hasta + ' ' + (this.horaHasta || '23:59')) return 'El inicio no puede ser posterior al fin.';
                    return '';
                } }"
            x-on:abrir-imprimir-pases.window="abierto = true; $nextTick(() => $refs.origen.focus())"
            x-show="abierto" x-cloak x-on:keydown.escape.window="abierto = false"
            class="sirex-modal-fondo" x-on:click.self="abierto = false">
            <form method="GET" action="{{ route('expedientes.ipv.pases.imprimir') }}" target="_blank"
                x-on:submit="if (error) { $event.preventDefault(); return; } abierto = false"
                class="sirex-modal" role="dialog" aria-modal="true" aria-labelledby="titulo-imprimir-pases">
                <div class="sirex-modal-cabeza">
                    <div class="sirex-modal-icono">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" /></svg>
                    </div>
                    <div>
                        <h3 id="titulo-imprimir-pases" class="sirex-modal-titulo">Imprimir pases</h3>
                        <p class="sirex-modal-subtitulo">Planilla de pases emitidos por la oficina, con columna para la firma.</p>
                    </div>
                </div>
                <div class="sirex-modal-cuerpo space-y-3">
                    <div>
                        <label class="sirex-etiqueta" for="planilla-origen">Oficina origen</label>
                        <select id="planilla-origen" name="origen" x-ref="origen" class="sirex-campo">
                            <option value="">Todas las oficinas</option>
                            @foreach ($oficinas as $ofi)
                                <option value="{{ $ofi->id }}" @selected($origenPlanilla === $ofi->id)>{{ $ofi->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="sirex-etiqueta" for="planilla-desde">Desde</label>
                            <input id="planilla-desde" type="date" name="desde" x-model="desde" required class="sirex-campo" />
                        </div>
                        <div>
                            <label class="sirex-etiqueta" for="planilla-hora-desde">Hora</label>
                            <input id="planilla-hora-desde" type="time" name="hora_desde" x-model="horaDesde" class="sirex-campo" />
                        </div>
                        <div>
                            <label class="sirex-etiqueta" for="planilla-hasta">Hasta</label>
                            <input id="planilla-hasta" type="date" name="hasta" x-model="hasta" required class="sirex-campo" />
                        </div>
                        <div>
                            <label class="sirex-etiqueta" for="planilla-hora-hasta">Hora</label>
                            <input id="planilla-hora-hasta" type="time" name="hora_hasta" x-model="horaHasta" class="sirex-campo" />
                        </div>
                    </div>
                    <p class="sirex-error" x-show="error" x-text="error" role="alert"></p>
                </div>
                <div class="sirex-modal-pie">
                    <button type="button" x-on:click="abierto = false" class="sirex-boton sirex-boton-secundario">Cancelar</button>
                    <button type="submit" class="sirex-boton sirex-boton-primario" x-bind:disabled="!! error">Imprimir</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Búsqueda y filtros en una sola barra: la búsqueda siempre a la vista; "Oficina" y "Fecha" se abren al tocarlos
         y lo que está filtrando queda como chips que se quitan con la ×. --}}
    @php
        $oficinaElegida = $oficinaId ? $oficinas->firstWhere('id', $oficinaId)?->nombre : null;
        $fmt = fn (string $f) => $f !== '' ? \Carbon\Carbon::parse($f)->format('d/m/Y') : null;
        $textoFecha = match (true) {
            $desde !== '' && $hasta !== '' => $fmt($desde).' – '.$fmt($hasta),
            $desde !== '' => 'desde '.$fmt($desde),
            $hasta !== '' => 'hasta '.$fmt($hasta),
            default => null,
        };
        $hayFiltros = $oficinaElegida !== null || $textoFecha !== null;
    @endphp
    <div class="sirex-glass-card relative z-20 rounded-[14px] p-2.5" x-data="{ panel: null, q: '' }"
        x-on:keydown.escape="panel = null" x-on:click.outside="panel = null">
        <div class="flex flex-wrap items-center gap-2">
            <label class="relative block min-w-0 flex-1 basis-full sm:basis-0">
                <span class="sr-only">Buscar</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-ipv-ink/45 dark:text-ipv-ink-dark/50"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="search" wire:model.live.debounce.400ms="texto"
                    x-init="if (window.matchMedia('(min-width: 640px)').matches) $el.focus()"
                    placeholder="Número (ej. 7780/440-2026), causante o asunto"
                    class="sirex-campo border-transparent bg-transparent py-2.5 pl-10 shadow-none hover:border-ipv-blue/20 dark:border-transparent dark:bg-transparent" />
            </label>

            <div class="flex flex-1 gap-2 sm:flex-none">
                <button type="button" x-on:click="panel = panel === 'oficina' ? null : 'oficina'; q = ''; if (panel) $nextTick(() => $refs.buscarOficina.focus())"
                    :aria-expanded="(panel === 'oficina').toString()" aria-controls="panel-oficina"
                    @class(['sirex-boton flex-1 sm:flex-none', 'sirex-boton-secundario' => ! $oficinaElegida,
                        'border-ipv-blue/40 bg-ipv-blue/10 text-ipv-blue dark:border-ipv-blue-light/40 dark:bg-ipv-blue-light/15 dark:text-ipv-blue-light' => $oficinaElegida])>
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v16m14 0H5m14 0h2M5 21H3m6-14h2m-2 4h2m2-4h2m-2 4h2m-4 10v-4h4v4" /></svg>
                    Oficina
                    @if ($oficinaElegida)<span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span><span class="sr-only">(filtrando)</span>@endif
                </button>
                <button type="button" x-on:click="panel = panel === 'fecha' ? null : 'fecha'"
                    :aria-expanded="(panel === 'fecha').toString()" aria-controls="panel-fecha"
                    @class(['sirex-boton flex-1 sm:flex-none', 'sirex-boton-secundario' => ! $textoFecha,
                        'border-ipv-blue/40 bg-ipv-blue/10 text-ipv-blue dark:border-ipv-blue-light/40 dark:bg-ipv-blue-light/15 dark:text-ipv-blue-light' => $textoFecha])>
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 11h18" /></svg>
                    Fecha
                    @if ($textoFecha)<span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span><span class="sr-only">(filtrando)</span>@endif
                </button>
            </div>
        </div>

        {{-- Panel: oficina donde está (con buscador: son muchas) --}}
        <div id="panel-oficina" x-show="panel === 'oficina'" x-cloak role="dialog" aria-label="Filtrar por oficina"
            x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-2 rounded-xl border border-ipv-blue/15 bg-white p-2 shadow-xl sm:absolute sm:right-2.5 sm:top-full sm:z-30 sm:w-[24rem] dark:border-white/10 dark:bg-[#141c26]">
            <input type="search" x-ref="buscarOficina" x-model="q" placeholder="Buscar oficina…" aria-label="Buscar oficina" class="sirex-campo mb-2" />
            <ul class="max-h-72 overflow-y-auto text-sm" x-data="{ oficinas: @js($oficinas->map(fn ($o) => ['id' => $o->id, 'nombre' => $o->nombre])->values()) }">
                <li>
                    <button type="button" x-on:click="$wire.set('oficinaId', null); panel = null"
                        @class(['flex w-full items-center justify-between rounded-lg px-3 py-2 text-left hover:bg-ipv-blue/[0.08] dark:hover:bg-white/[0.06]', 'font-semibold text-ipv-blue dark:text-ipv-blue-light' => ! $oficinaId])>
                        Cualquier oficina
                    </button>
                </li>
                <template x-for="o in oficinas.filter((o) => q === '' || o.nombre.toLowerCase().includes(q.toLowerCase())).slice(0, 80)" :key="o.id">
                    <li>
                        <button type="button" x-on:click="$wire.set('oficinaId', o.id); panel = null"
                            class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-ipv-ink/85 hover:bg-ipv-blue/[0.08] dark:text-ipv-ink-dark/85 dark:hover:bg-white/[0.06]"
                            :class="o.id === {{ (int) $oficinaId }} && 'font-semibold text-ipv-blue dark:text-ipv-blue-light'">
                            <span x-text="o.nombre"></span>
                        </button>
                    </li>
                </template>
                <li x-show="q !== '' && ! oficinas.some((o) => o.nombre.toLowerCase().includes(q.toLowerCase()))" class="px-3 py-2 text-ipv-ink/60 dark:text-ipv-ink-dark/60">Ninguna oficina con ese nombre.</li>
            </ul>
        </div>

        {{-- Panel: fecha de inicio del expediente --}}
        <div id="panel-fecha" x-show="panel === 'fecha'" x-cloak role="dialog" aria-label="Filtrar por fecha de inicio"
            x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-2 space-y-3 rounded-xl border border-ipv-blue/15 bg-white p-3 shadow-xl sm:absolute sm:right-2.5 sm:top-full sm:z-30 sm:w-[24rem] dark:border-white/10 dark:bg-[#141c26]">
            <p class="text-sm font-semibold text-ipv-ink dark:text-ipv-ink-dark">Iniciado entre</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach (['mes' => 'Este mes', '30' => 'Últimos 30 días', 'anio' => 'Este año'] as $clave => $etiqueta)
                    <button type="button" wire:click="rango('{{ $clave }}')" class="sirex-res-chip">{{ $etiqueta }}</button>
                @endforeach
            </div>
            <div class="grid grid-cols-2 gap-2">
                <label class="block"><span class="sirex-etiqueta">Desde</span>
                    <input type="date" wire:model.live="desde" class="sirex-campo" />
                </label>
                <label class="block"><span class="sirex-etiqueta">Hasta</span>
                    <input type="date" wire:model.live="hasta" class="sirex-campo" />
                </label>
            </div>
            @if ($desde !== '' && $hasta !== '' && $desde > $hasta)
                <p class="sirex-error">La fecha "desde" es posterior a "hasta": no va a haber resultados.</p>
            @endif
            <div class="flex justify-end">
                <button type="button" x-on:click="panel = null" class="sirex-boton sirex-boton-primario sirex-boton-chico">Listo</button>
            </div>
        </div>
    </div>

    {{-- Lo que está filtrando (se quita con la ×) y el total --}}
    <div class="flex flex-wrap items-center gap-2 text-sm">
        @if ($oficinaElegida)
            <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-ipv-blue/10 py-1 pl-3 pr-1 font-medium text-ipv-blue dark:bg-ipv-blue-light/15 dark:text-ipv-blue-light">
                <span class="truncate">Está en: {{ $oficinaElegida }}</span>
                <button type="button" wire:click="$set('oficinaId', null)" aria-label="Quitar filtro de oficina" class="grid size-6 shrink-0 place-items-center rounded-full hover:bg-ipv-blue/15">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </span>
        @endif
        @if ($textoFecha)
            <span class="inline-flex items-center gap-1 rounded-full bg-ipv-blue/10 py-1 pl-3 pr-1 font-medium text-ipv-blue dark:bg-ipv-blue-light/15 dark:text-ipv-blue-light">
                Iniciado {{ $textoFecha }}
                <button type="button" wire:click="quitarFechas" aria-label="Quitar filtro de fecha" class="grid size-6 place-items-center rounded-full hover:bg-ipv-blue/15">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </span>
        @endif
        @if ($hayFiltros || $texto !== '')
            <button type="button" wire:click="limpiar" class="font-semibold text-ipv-blue hover:underline dark:text-ipv-blue-light">Limpiar todo</button>
        @endif
        @unless ($error)
            <span class="ml-auto flex items-center gap-2 text-ipv-ink/65 dark:text-ipv-ink-dark/65">
                <span wire:loading.delay class="text-ipv-blue dark:text-ipv-blue-light">Buscando…</span>
                <span wire:loading.delay.remove>{{ number_format($expedientes->total(), 0, ',', '.') }} expedientes</span>
            </span>
        @endunless
    </div>

    @if ($error)
        <div class="rounded-lg border border-ipv-magenta/30 bg-ipv-magenta/10 px-4 py-3 text-sm text-ipv-magenta dark:text-ipv-magenta-light">
            No se pudo consultar el sistema de expedientes del IPV. Probá de nuevo en unos minutos.
        </div>
    @else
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
