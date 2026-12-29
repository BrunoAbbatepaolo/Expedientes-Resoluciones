<div class="space-y-4" x-data="{ showFiltro: false, showNuevo: @js($abrirNuevo), showEditar: false, showPase: false, showBorrar: false }"
    x-on:modal-close.window="
        if ($event.detail.name === 'modal-filtro') showFiltro = false;
        if ($event.detail.name === 'modal-exp') showNuevo = false;
        if ($event.detail.name === 'modal-editarExpediente') showEditar = false;
        if ($event.detail.name === 'modal-realizarPase') showPase = false;
        if ($event.detail.name === 'modal-ConfirmarBorrado') showBorrar = false;
    ">
    @if (auth()->user()->permiso('expediente_ver'))
        @php
            $puedeEditarExp = (bool) auth()->user()->permiso('expediente_editar');
            $puedeEliminarExp = (bool) auth()->user()->permiso('expediente_eliminar');
        @endphp
        <x-expedientes-tabs activo="oficina" />

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">
                    {{ $oficinaUsuario->nombre ?? 'Sin oficina asignada' }}
                </h1>
                <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">Expedientes registrados en tu oficina y dónde están hoy en el IPV.</p>
            </div>
            <div class="flex gap-1 rounded-lg bg-black/[0.03] p-1 text-sm dark:bg-white/[0.05]" aria-label="Filtrar registro">
                @foreach (['expedientes' => 'Todos', 'expedientes.ingresados' => 'En la oficina', 'expedientes.egresados' => 'Egresados'] as $ruta => $etiqueta)
                    <a href="{{ route($ruta) }}" wire:navigate.hover wire:key="sub-{{ $ruta }}"
                        @if (request()->routeIs($ruta)) aria-current="page" @endif
                        class="rounded-md px-3 py-1.5 font-medium transition {{ request()->routeIs($ruta) ? 'bg-white text-ipv-blue shadow-sm dark:bg-white/[0.12] dark:text-ipv-ink-dark' : 'text-ipv-ink/60 hover:text-ipv-ink dark:text-ipv-ink-dark/60 dark:hover:text-ipv-ink-dark' }}">
                        {{ $etiqueta }}
                    </a>
                @endforeach
            </div>
        </div>

        @if ($sinOficina)
            <div class="flex items-start gap-3 rounded-lg border border-ipv-gold/40 bg-ipv-gold/10 px-4 py-3 text-sm dark:border-ipv-gold/25">
                <svg class="mt-0.5 size-5 shrink-0 text-ipv-gold-ink dark:text-ipv-gold-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 1.82 18a1.5 1.5 0 0 0 1.29 2.25h17.78A1.5 1.5 0 0 0 22.18 18L13.71 3.86a1.5 1.5 0 0 0-2.62 0Z" />
                </svg>
                <div>
                    <p class="font-semibold text-ipv-gold-ink dark:text-ipv-gold-light">No tenés una oficina asignada</p>
                    <p class="mt-0.5 text-ipv-gold-ink/80 dark:text-ipv-gold-light/80">
                        No vas a poder ver ni cargar expedientes hasta que un administrador te asigne una oficina en Usuarios.
                    </p>
                </div>
            </div>
        @endif

        <div class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
            <div class="relative w-full sm:w-1/3">
                <svg class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-ipv-ink/40 dark:text-ipv-ink-dark/45"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="text" wire:model.live="search" placeholder="Buscar expediente..."
                    class="w-full rounded-lg border border-ipv-blue/20 bg-white/80 py-2 pl-10 pr-4 text-sm text-ipv-ink focus:outline-none focus:ring-2 focus:ring-ipv-blue/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark" />
            </div>
            <div class="flex gap-2">
                <button type="button" @click="showFiltro = true"
                    class="cursor-pointer rounded-lg border border-ipv-blue/20 bg-white/70 px-4 py-2 text-sm font-medium text-ipv-ink/80 hover:bg-white dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark/85 dark:hover:bg-white/[0.1]">
                    Filtrar
                </button>
                @if (auth()->user()->permiso('expediente_editar'))
                    <button type="button" @click="showNuevo = true"
                        class="cursor-pointer rounded-lg bg-ipv-blue px-4 py-2 text-sm font-semibold text-white hover:bg-ipv-blue-dark">
                        Nuevo Expediente
                    </button>
                @endif
            </div>
        </div>

        <div class="sirex-glass-card overflow-x-auto rounded-[14px] transition-opacity duration-150" wire:loading.delay.class="opacity-50 pointer-events-none" aria-live="polite">
            @if ($tipoVista === 'entrantes')
                <table class="w-full table-fixed sm:min-w-[640px]">
                    <thead>
                        <tr>
                            <th class="w-[110px] px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50">Número</th>
                            <th class="hidden w-[180px] px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 sm:table-cell">Causante</th>
                            <th class="px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 sm:w-[180px]">Origen</th>
                            <th class="hidden w-[100px] px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 sm:table-cell">Fecha</th>
                            <th class="w-[100px] px-4 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ipv-blue/10 dark:divide-white/10">
                        @forelse ($expedientes as $pase)
                            <tr wire:key="pase-{{ $pase->id }}" class="hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                                <td wire:click="verDetalle({{ $pase->expediente_id }})"
                                    class="cursor-pointer overflow-hidden text-ellipsis whitespace-nowrap px-4 py-2.5 text-center text-sm text-ipv-ink dark:text-ipv-ink-dark">
                                    {{ $pase->expediente->num_exp ?? '-' }}
                                </td>
                                <td class="hidden overflow-hidden text-ellipsis whitespace-nowrap px-4 py-2.5 text-center text-sm text-ipv-ink dark:text-ipv-ink-dark sm:table-cell">
                                    {{ $this->formatearCausante($pase->expediente->causante ?? '-') }}
                                </td>
                                <td class="overflow-hidden text-ellipsis whitespace-nowrap px-4 py-2.5 text-center text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70">
                                    {{ $pase->oficinaOrigen->nombre ?? '-' }}
                                </td>
                                <td class="hidden overflow-hidden text-ellipsis whitespace-nowrap px-4 py-2.5 text-center text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70 sm:table-cell">
                                    {{ $this->obtenerDMY($pase->fecha) }}
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    @if (auth()->user()->permiso('expediente_editar'))
                                        <button type="button" wire:click="aceptarPase({{ $pase->id }})"
                                            class="cursor-pointer rounded-lg bg-ipv-blue px-3 py-1.5 text-xs font-semibold text-white hover:bg-ipv-blue-dark">
                                            Aceptar
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-vacio icono="caja">No hay expedientes entrantes.</x-vacio>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="w-full">
                    <thead>
                        <tr>
                            <th class="whitespace-nowrap px-2.5 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50">Número</th>
                            <th class="sirex-col-fojas hidden whitespace-nowrap px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 xl:table-cell">Fojas</th>
                            <th class="hidden whitespace-nowrap px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 sm:table-cell">Ingreso</th>
                            <th class="hidden px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 sm:table-cell">Causante</th>
                            <th class="hidden px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 lg:table-cell">Asunto</th>
                            <th class="px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50">Hoy está en (IPV)</th>
                            <th class="hidden whitespace-nowrap px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50 md:table-cell">Salida</th>
                            @if ($puedeEditarExp || $puedeEliminarExp)
                                <th class="whitespace-nowrap px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wide text-ipv-ink/50 dark:text-ipv-ink-dark/50">Acciones</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ipv-blue/10 dark:divide-white/10">
                        @forelse ($expedientes as $expediente)
                            <tr wire:key="exp-{{ $expediente->id }}" class="hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                                <td wire:click="verDetalle({{ $expediente->id }})"
                                    class="cursor-pointer whitespace-nowrap px-2.5 py-2.5 text-center text-sm text-ipv-ink dark:text-ipv-ink-dark">
                                    {{ $expediente->num_exp }}
                                </td>
                                <td class="sirex-col-fojas hidden whitespace-nowrap px-2 py-2.5 text-center text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70 xl:table-cell">
                                    {{ $expediente->folio }}
                                </td>
                                <td class="hidden whitespace-nowrap px-2 py-2.5 text-center text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70 sm:table-cell">
                                    {{ $this->obtenerDMY($expediente->fecha_ingreso) }}
                                </td>
                                <td class="hidden px-2 py-2.5 text-center sm:table-cell">
                                    <div class="mx-auto max-w-[125px] truncate text-sm text-ipv-ink dark:text-ipv-ink-dark" title="{{ $this->formatearCausante($expediente->causante) }}">
                                        {{ $this->formatearCausante($expediente->causante) }}
                                    </div>
                                </td>
                                <td class="hidden px-2 py-2.5 text-center lg:table-cell">
                                    <div class="mx-auto max-w-[155px] truncate text-sm text-ipv-ink/70 xl:max-w-[170px] dark:text-ipv-ink-dark/70" title="{{ $expediente->asunto }}">{{ $expediente->asunto }}</div>
                                </td>
                                <td class="px-2 py-2.5 text-center text-sm">
                                    <div class="mx-auto max-w-[180px]">
                                        @php($ipv = $ubicacionesIpv->get($expediente->num_exp))
                                        @if ($ipv)
                                            <a href="{{ route('expedientes.ipv.ficha', $ipv->id) }}" wire:navigate.hover
                                                class="group inline-flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-0.5 rounded-md px-1.5 py-0.5 transition hover:bg-ipv-blue/[0.06] sm:flex-nowrap"
                                                title="Ver recorrido completo">
                                                <span class="text-ipv-ink/80 sm:truncate group-hover:text-ipv-blue dark:text-ipv-ink-dark/80 dark:group-hover:text-ipv-blue-light">{{ $ipv->ubicacion ?? 'Sin pases' }}</span>
                                                <x-dias-badge :dias="$ipv->dias_en_ubicacion" />
                                            </a>
                                        @else
                                            <span class="text-xs text-ipv-ink/40 dark:text-ipv-ink-dark/40">No figura en IPV</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="hidden whitespace-nowrap px-2 py-2.5 text-center text-sm text-ipv-ink/70 dark:text-ipv-ink-dark/70 md:table-cell">
                                    {{ $this->obtenerDMY($expediente->fecha_salida) }}
                                </td>
                                @if ($puedeEditarExp || $puedeEliminarExp)
                                    <td class="whitespace-nowrap px-2 py-2.5 text-center">
                                        <div class="relative inline-block"
                                            x-data="{
                                                open: false,
                                                estilo: '',
                                                // El menú va fijo (no lo recorta el overflow-x-auto de la tabla) y se abre hacia arriba si abajo no entra.
                                                alternar() {
                                                    this.open = ! this.open;
                                                    if (! this.open) return;
                                                    const r = this.$refs.boton.getBoundingClientRect();
                                                    const alto = 180;
                                                    const arriba = window.innerHeight - r.bottom < alto && r.top > alto;
                                                    this.estilo = `right: ${Math.max(8, window.innerWidth - r.right)}px; ` + (arriba ? `bottom: ${window.innerHeight - r.top + 6}px` : `top: ${r.bottom + 6}px`);
                                                },
                                            }"
                                            @click.outside="open = false" @keydown.escape="open = false" @scroll.window="open = false" @resize.window="open = false">
                                            <button type="button" x-ref="boton" @click="alternar()" :aria-expanded="open" aria-label="Acciones del expediente {{ $expediente->num_exp }}"
                                                class="cursor-pointer rounded-lg bg-black/[0.04] p-2 transition-colors duration-200 hover:bg-black/[0.08] dark:bg-white/[0.06] dark:hover:bg-white/[0.12]">
                                                <svg class="size-5 text-ipv-ink/70 dark:text-ipv-ink-dark/70" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M12 3c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 14c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0-7c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z" />
                                                </svg>
                                            </button>

                                            <div x-show="open" x-cloak :style="estilo"
                                                x-transition:enter="transition ease-out duration-200"
                                                x-transition:enter-start="opacity-0 scale-95"
                                                x-transition:enter-end="opacity-100 scale-100"
                                                x-transition:leave="transition ease-in duration-75"
                                                x-transition:leave-start="opacity-100 scale-100"
                                                x-transition:leave-end="opacity-0 scale-95"
                                                class="fixed z-50 w-48 origin-top-right overflow-hidden rounded-lg bg-white shadow-xl ring-1 ring-ipv-blue/15 dark:bg-slate-800 dark:ring-white/10">
                                                @if ($puedeEditarExp)
                                                <button wire:click="editar({{ $expediente->id }})" @click="open = false; showEditar = true"
                                                    class="flex w-full cursor-pointer items-center gap-2 px-4 py-3 text-left text-sm text-ipv-ink/80 transition-all duration-200 hover:bg-ipv-blue hover:text-white dark:text-ipv-ink-dark/85">
                                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                    Editar expediente
                                                </button>
                                                @if ($pasesInternos)
                                                <button wire:click="abrirPase({{ $expediente->id }})" @click="open = false; showPase = true"
                                                    class="flex w-full cursor-pointer items-center gap-2 px-4 py-3 text-left text-sm text-ipv-ink/80 transition-all duration-200 hover:bg-emerald-500 hover:text-white dark:text-ipv-ink-dark/85">
                                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M17 8l4 4m0 0l-4 4m4-4H3" />
                                                    </svg>
                                                    Realizar pase
                                                </button>
                                                @endif
                                                @endif
                                                @if ($puedeEliminarExp)
                                                <button wire:click="confirmarBorrado({{ $expediente->id }})" @click="open = false; showBorrar = true"
                                                    class="flex w-full cursor-pointer items-center gap-2 px-4 py-3 text-left text-sm text-ipv-magenta transition-all duration-200 hover:bg-ipv-magenta hover:text-white">
                                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                    Eliminar expediente
                                                </button>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <x-vacio icono="buscar">No se encontraron expedientes.</x-vacio>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>

        <div class="mt-4">
            {{ $expedientes->links() }}
        </div>

        @include('livewire.modal-filtros')
        @include('livewire.Expedientes.modal-NuevoExpediente')
        @include('livewire.Expedientes.modal-EditarExpediente')
        @if ($pasesInternos)
            @include('livewire.Expedientes.modal-RealizarPase')
        @endif
        @include('livewire.modal-ConfirmarBorrado')
    @else
        <div class="flex items-start gap-3 rounded-lg border border-ipv-magenta/30 bg-ipv-magenta/10 px-4 py-3 text-sm text-ipv-magenta">
            <svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <rect x="4.5" y="10.5" width="15" height="9.5" rx="2" stroke-width="2" />
                <path stroke-width="2" d="M8 10.5V7a4 4 0 0 1 8 0v3.5" />
            </svg>
            <p>No tenés permiso para ver expedientes. Pedile a un administrador que te lo habilite en Usuarios.</p>
        </div>
    @endif
</div>
