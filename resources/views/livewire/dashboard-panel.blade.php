{{-- Registro propio de SiRex (lo cargado en "Mi oficina"); lo del sistema de expedientes del IPV está en el tablero de arriba. --}}
<section class="flex min-w-0 flex-1 flex-col gap-4" aria-labelledby="registro-sirex">

    @php
        $metricas = [
            ['mostrar' => $verExpedientes, 'label' => 'Activos registrados', 'valor' => $activos, 'icon' => 'M4 4a2 2 0 0 1 2-2h4.6a2 2 0 0 1 1.4.6L15.4 6a2 2 0 0 1 .6 1.4V16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4Z'],
            ['mostrar' => $verExpedientes, 'label' => 'Ingresados este mes', 'valor' => $ingresados, 'icon' => 'M12 4v12m0 0-4-4m4 4 4-4M4 18h16'],
            ['mostrar' => $verExpedientes, 'label' => 'Egresados este mes', 'valor' => $egresados, 'icon' => 'M12 20V8m0 0 4 4m-4-4-4 4M4 6h16'],
            ['mostrar' => $verResoluciones, 'label' => 'Resoluciones del mes', 'valor' => $resoluciones, 'icon' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        ];
        $metricas = array_filter($metricas, fn ($m) => $m['mostrar']);
    @endphp

    <div>
        <h2 id="registro-sirex" class="text-lg font-semibold text-ipv-ink dark:text-ipv-ink-dark">Registro de mi oficina en SiRex</h2>
        <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">Lo cargado en "Mi oficina" de SiRex (no incluye el sistema de expedientes del IPV).</p>
    </div>

    @if ($metricas)
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($metricas as $m)
            <div class="sirex-glass-card rounded-[14px] p-3.5 sm:p-5">
                <div class="mb-3 flex items-start justify-between gap-2 sm:items-center">
                    <span class="text-xs font-semibold text-ipv-ink/65 dark:text-ipv-ink-dark/65">{{ $m['label'] }}</span>
                    <div class="flex size-[30px] shrink-0 items-center justify-center rounded-lg bg-ipv-blue/12 dark:bg-ipv-blue-light/20">
                        <svg class="size-4 text-ipv-blue dark:text-ipv-blue-light" viewBox="0 0 24 24" fill="none" aria-hidden="true"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="{{ $m['icon'] }}" />
                        </svg>
                    </div>
                </div>
                <p class="text-2xl font-bold leading-none tabular-nums text-ipv-ink dark:text-ipv-ink-dark">{{ number_format($m['valor'], 0, ',', '.') }}</p>
            </div>
        @endforeach
    </div>
    @endif

    <div class="grid grid-cols-1 items-start gap-5 {{ $verExpedientes ? 'xl:grid-cols-[1.3fr_1fr]' : '' }}">

        {{-- Expedientes recientes (solo con permiso de ver expedientes) --}}
        @if ($verExpedientes)
        <div class="sirex-glass-card min-w-0 overflow-hidden rounded-[14px]">
            <div class="flex items-center justify-between gap-3 border-b border-ipv-blue/10 px-5 py-4 dark:border-white/10">
                <h3 class="text-base font-semibold text-ipv-ink dark:text-ipv-ink-dark">Expedientes recientes</h3>
                <a href="{{ route('expedientes') }}" wire:navigate
                    class="whitespace-nowrap text-sm font-semibold text-ipv-blue hover:underline dark:text-ipv-blue-light">
                    Ver todos →
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs font-semibold text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                            <th class="px-3 py-2.5 sm:px-5">Número</th>
                            <th class="px-3 py-2.5 sm:px-5">Asunto</th>
                            <th class="hidden px-3 py-2.5 sm:px-5 sm:table-cell">Ingreso</th>
                            <th class="hidden px-3 py-2.5 sm:px-5 sm:table-cell xl:hidden 2xl:table-cell">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recientes as $exp)
                            @php $egresado = (bool) $exp->fecha_salida; @endphp
                            {{-- Toda la fila abre el detalle; el número es el enlace real (teclado y lector de pantalla). --}}
                            <tr wire:key="reciente-{{ $exp->id }}" x-data
                                @click="if (! $event.target.closest('a')) $refs.link.click()"
                                class="cursor-pointer border-t border-ipv-blue/10 transition-colors hover:bg-black/[0.03] dark:border-white/10 dark:hover:bg-white/[0.04]">
                                <td class="whitespace-nowrap px-3 py-3 sm:px-5">
                                    <a x-ref="link" href="{{ route('expedientes.detalle', $exp->id) }}" wire:navigate
                                        class="font-mono font-semibold text-ipv-blue hover:underline dark:text-ipv-blue-light">{{ $exp->num_exp }}</a>
                                    @if ($egresado)
                                        <span class="sr-only">(egresado)</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 sm:px-5">
                                    <p class="max-w-[220px] truncate text-ipv-ink dark:text-ipv-ink-dark">{{ $exp->asunto }}</p>
                                    @if($exp->causante)
                                        <p class="truncate text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $exp->causante }}</p>
                                    @endif
                                </td>
                                <td class="hidden whitespace-nowrap px-3 py-3 sm:px-5 tabular-nums text-ipv-ink/65 dark:text-ipv-ink-dark/65 sm:table-cell">{{ \Carbon\Carbon::parse($exp->fecha_ingreso)->format('d/m/Y') }}</td>
                                <td class="hidden px-3 py-3 sm:px-5 sm:table-cell xl:hidden 2xl:table-cell">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-semibold
                                        {{ $egresado
                                            ? 'border-ipv-ink/15 bg-ipv-ink/[0.06] text-ipv-ink/65 dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark/70'
                                            : 'border-ipv-blue/25 bg-ipv-blue/12 text-ipv-blue dark:bg-ipv-blue-light/25 dark:text-ipv-blue-light' }}">
                                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                        {{ $egresado ? 'Egresado' : 'Activo' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <x-vacio icono="caja">No hay expedientes registrados para esta oficina.</x-vacio>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- Calendario de tareas --}}
        <div wire:loading.delay.class="opacity-50" class="transition-opacity duration-300">
            <livewire:dashboard-calendar />
        </div>
    </div>
</section>
