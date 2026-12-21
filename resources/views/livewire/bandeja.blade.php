<div class="space-y-5">
    @php
        $tabs = [
            'entrantes' => ['Entrantes', 'Te las enviaron: aceptalas o rechazalas.', 'M22 12h-6l-2 3h-4l-2-3H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z'],
            'pendientes' => ['Pendientes', 'Aceptadas por tu oficina, para trabajar.', 'M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11'],
            'rechazadas' => ['Rechazadas', 'Las que enviaste y te devolvieron: corregilas y reenvialas.', 'M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 0 11H11'],
            'enviados' => ['Enviados', 'Constancia de lo que salió de tu oficina.', 'M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z'],
        ];
        $estadoChip = [
            'enviado' => ['En camino', 'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-200'],
            'aceptado' => ['Aceptada', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-200'],
            'rechazado' => ['Rechazada', 'bg-ipv-magenta/10 text-ipv-magenta dark:text-ipv-magenta-light'],
            'cancelado' => ['Cancelada', 'bg-black/[0.05] text-ipv-ink/60 dark:bg-white/[0.07] dark:text-ipv-ink-dark/60'],
        ];
        $fecha = fn ($f) => $f?->format('d/m/Y H:i');
    @endphp

    <header>
        <h1 class="text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">Bandeja de resoluciones</h1>
        <p class="text-sm text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $tabs[$tab][1] }}</p>
    </header>

    <nav class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 [scrollbar-width:none]" role="tablist" aria-label="Bandeja">
        @foreach ($tabs as $clave => [$titulo, , $icono])
            <button type="button" role="tab" wire:click="$set('tab', '{{ $clave }}')" aria-selected="{{ $tab === $clave ? 'true' : 'false' }}"
                @class(['sirex-res-chip', 'is-on' => $tab === $clave])>
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icono }}" /></svg>
                {{ $titulo }}
                @if (($conteos[$clave] ?? 0) > 0)
                    <span class="rounded-full bg-ipv-gold px-1.5 text-[11px] font-extrabold text-ipv-gold-ink">{{ $conteos[$clave] }}</span>
                @endif
            </button>
        @endforeach
    </nav>

    <div class="sirex-glass-card overflow-hidden rounded-[16px]" wire:loading.delay.class="opacity-60" aria-live="polite">
        <ul class="divide-y divide-ipv-blue/[0.08] dark:divide-white/[0.07]">
            @forelse ($pases as $pase)
                @php
                    $res = $pase->resolucion;
                    $esNota = \App\Services\Resoluciones\Tipos::esNota($res?->tipo);
                    $titulo = $res?->numero_resolucion ? 'Resolución '.$res->numero_resolucion : ($esNota ? 'Nota' : 'Resolución sin número');
                    [$estadoTexto, $estadoClase] = $estadoChip[$pase->estado] ?? [$pase->estado, ''];
                @endphp
                <li wire:key="pase-{{ $pase->id }}" class="sirex-res-fila flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:px-5" style="--i: {{ min($loop->index, 14) }}">
                    <div class="min-w-0 flex-1 space-y-1">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $titulo }}</span>
                            <span class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">{{ $res?->tipo ? \App\Services\Resoluciones\Tipos::nombre($res->tipo) : '' }}</span>
                            @if (in_array($tab, ['enviados', 'rechazadas'], true))
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $estadoClase }}">{{ $estadoTexto }}</span>
                            @endif
                        </p>
                        <p class="text-sm text-ipv-ink/75 dark:text-ipv-ink-dark/75">
                            Expte. <span class="font-mono">{{ $res?->numero_exp ?? '—' }}</span>
                            · {{ $pase->oficinaOrigen?->nombre ?? '—' }} → <strong>{{ $pase->oficinaDestino?->nombre ?? '—' }}</strong>
                            · {{ $pase->motivoTexto() }}
                        </p>
                        <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">
                            Envió {{ $pase->usuarioEnvia?->name ?? '—' }} el {{ $fecha($pase->fecha_envio) }}
                            @if ($pase->fecha_recepcion)
                                · {{ $pase->estado === 'rechazado' ? 'Rechazó' : 'Recibió' }} {{ $pase->usuarioRecibe?->name ?? '—' }} el {{ $fecha($pase->fecha_recepcion) }}
                            @endif
                            @if ($pase->finalizado_at)
                                · Finalizó {{ $pase->finalizadoPor?->name ?? '—' }} el {{ $fecha($pase->finalizado_at) }}
                            @endif
                            @if ($tab === 'pendientes')
                                · Asignada a: {{ $pase->asignadoA?->name ?? 'nadie todavía' }}
                            @endif
                        </p>
                        @if ($pase->observacion)
                            <p class="text-xs italic text-ipv-ink/65 dark:text-ipv-ink-dark/65">“{{ $pase->observacion }}”</p>
                        @endif
                        @if ($pase->estado === 'rechazado' && $pase->observacion_recepcion)
                            <p class="text-xs font-medium text-ipv-magenta dark:text-ipv-magenta-light">Motivo del rechazo: {{ $pase->observacion_recepcion }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($res)
                            <a href="{{ $res->urlPdf() ?? route('resoluciones.imprimir', $res) }}" target="_blank" rel="noopener" class="sirex-boton sirex-boton-secundario sirex-boton-chico">Ver PDF</a>
                        @endif
                        @if ($puedeNumerar && $pase->motivo === 'numerar' && $res && ! $res->numero_resolucion && in_array($tab, ['entrantes', 'pendientes'], true))
                            <button type="button" wire:click="abrirNumerar({{ $pase->id }})" class="sirex-boton sirex-boton-primario sirex-boton-chico">Asignar número</button>
                            @if ($tab === 'entrantes')
                                <button type="button" wire:click="abrirRechazo({{ $pase->id }})" class="sirex-boton sirex-boton-peligro sirex-boton-chico">Rechazar</button>
                            @endif
                        @elseif ($puedeRecibir && $tab === 'entrantes')
                            <button type="button" wire:click="aceptar({{ $pase->id }})" wire:loading.attr="disabled" class="sirex-boton sirex-boton-primario sirex-boton-chico">Aceptar</button>
                            <button type="button" wire:click="abrirRechazo({{ $pase->id }})" class="sirex-boton sirex-boton-peligro sirex-boton-chico">Rechazar</button>
                        @elseif ($puedeRecibir && $tab === 'pendientes' && $pase->motivo !== 'numerar')
                            <button type="button" wire:click="finalizar({{ $pase->id }})" data-confirmar="¿Marcar como finalizada?" data-confirmar-texto="Sale de los pendientes de la oficina." data-confirmar-boton="Finalizar"
                                class="sirex-boton sirex-boton-primario sirex-boton-chico">Finalizar</button>
                        @elseif ($puedeEnviar && $tab === 'rechazadas' && $res)
                            @if (\App\Services\Resoluciones\Versiones::documentoCorregible($res))
                                <a href="{{ route('resoluciones.crear', ['tipo' => $res->tipo, 'corregir' => $res->id]) }}" wire:navigate class="sirex-boton sirex-boton-secundario sirex-boton-chico">Corregir</a>
                            @endif
                            <button type="button" wire:click="reenviar({{ $pase->id }})" data-confirmar="¿Reenviar a {{ $pase->oficinaDestino?->nombre ?? 'la misma oficina' }}?" data-confirmar-texto="Va de nuevo a la misma oficina, con el mismo motivo." data-confirmar-boton="Reenviar"
                                class="sirex-boton sirex-boton-primario sirex-boton-chico">Reenviar</button>
                        @elseif ($puedeEnviar && $tab === 'enviados' && $pase->estado === 'enviado')
                            <button type="button" wire:click="cancelar({{ $pase->id }})" data-confirmar="¿Cancelar el pase?" data-confirmar-texto="La oficina destino deja de verla." data-confirmar-boton="Cancelar pase" data-confirmar-tono="peligro"
                                class="sirex-boton sirex-boton-secundario sirex-boton-chico">Cancelar pase</button>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-8">
                    <x-vacio icono="buscar">
                        {{ match ($tab) { 'pendientes' => 'No hay resoluciones pendientes en tu oficina.', 'enviados' => 'Tu oficina todavía no envió resoluciones.', 'rechazadas' => 'No te rechazaron resoluciones.', default => 'No hay resoluciones por recibir.' } }}
                    </x-vacio>
                </li>
            @endforelse
        </ul>
    </div>

    @if ($pases->hasPages())
        <div class="px-1">{{ $pases->links() }}</div>
    @endif

    {{-- Asignar número (oficina numeradora): solo el número; la resolución vuelve a la oficina que la creó. --}}
    <div x-data x-show="$wire.numerandoId !== null" x-cloak x-on:keydown.escape.window="$wire.cerrarNumerar()"
        class="sirex-modal-fondo" x-on:click.self="$wire.cerrarNumerar()">
        <div class="sirex-modal" role="dialog" aria-modal="true" aria-labelledby="titulo-numerar">
            <div class="sirex-modal-cabeza">
                <div class="sirex-modal-icono">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 9h14M5 15h14M11 4 7 20M17 4l-4 16" /></svg>
                </div>
                <div>
                    <h3 id="titulo-numerar" class="sirex-modal-titulo">Asignar número</h3>
                    <p class="sirex-modal-subtitulo">Vuelve a la oficina que la creó, con el número. El texto no se modifica.</p>
                </div>
            </div>
            <div class="sirex-modal-cuerpo">
                <label class="sirex-etiqueta" for="numero-asignado">Número de resolución</label>
                <input id="numero-asignado" wire:model="numeroAsignado" maxlength="20" class="sirex-campo font-mono" placeholder="Ej.: 124/2026" autocomplete="off">
                @error('numeroAsignado') <p class="sirex-error">{{ $message }}</p> @enderror
            </div>
            <div class="sirex-modal-pie">
                <button type="button" wire:click="cerrarNumerar" class="sirex-boton sirex-boton-secundario">Volver</button>
                <button type="button" wire:click="numerar" wire:loading.attr="disabled" wire:target="numerar" class="sirex-boton sirex-boton-primario">Asignar y devolver</button>
            </div>
        </div>
    </div>

    {{-- Rechazar: el motivo es obligatorio y lo ve la oficina que la envió. --}}
    <div x-data x-show="$wire.rechazandoId !== null" x-cloak x-on:keydown.escape.window="$wire.cerrarRechazo()"
        class="sirex-modal-fondo" x-on:click.self="$wire.cerrarRechazo()">
        <div class="sirex-modal" role="dialog" aria-modal="true" aria-labelledby="titulo-rechazo">
            <div class="sirex-modal-cabeza">
                <div class="sirex-modal-icono sirex-modal-icono-peligro">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </div>
                <div>
                    <h3 id="titulo-rechazo" class="sirex-modal-titulo">Rechazar resolución</h3>
                    <p class="sirex-modal-subtitulo">Vuelve a la oficina que la envió, con este motivo.</p>
                </div>
            </div>
            <div class="sirex-modal-cuerpo">
                <label class="sirex-etiqueta" for="motivo-rechazo">Motivo</label>
                <textarea id="motivo-rechazo" wire:model="motivoRechazo" rows="3" maxlength="1000" class="sirex-campo" placeholder="Ej.: falta la firma del interventor"></textarea>
                @error('motivoRechazo') <p class="sirex-error">{{ $message }}</p> @enderror
            </div>
            <div class="sirex-modal-pie">
                <button type="button" wire:click="cerrarRechazo" class="sirex-boton sirex-boton-secundario">Volver</button>
                <button type="button" wire:click="rechazar" wire:loading.attr="disabled" class="sirex-boton sirex-boton-peligro">Rechazar</button>
            </div>
        </div>
    </div>
</div>
