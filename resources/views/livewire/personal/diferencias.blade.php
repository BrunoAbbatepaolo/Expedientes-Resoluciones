<div class="space-y-4">
    <div>
        <x-rrhh.encabezado titulo="Diferencias SCO / mitiv" />
        <x-personal.fecha-datos />
    </div>

    <x-rrhh.aviso-error :mostrar="$error" />

    @if ($diferencias)
        <nav class="flex flex-wrap gap-1" aria-label="Dato que no coincide">
            @foreach ($campos as $clave => $etiqueta)
                <button type="button" wire:key="campo-{{ $clave }}" wire:click="$set('campo', '{{ $clave }}')"
                    @if ($campo === $clave) aria-current="page" @endif
                    class="rounded-lg px-3 py-1.5 text-sm transition {{ $campo === $clave ? 'bg-ipv-blue font-semibold text-white' : 'text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5' }}">
                    {{ $etiqueta }}
                    <span class="ml-1 tabular-nums {{ $campo === $clave ? 'text-white/85' : 'text-ipv-ink/55 dark:text-ipv-ink-dark/55' }}">{{ $resumen[$clave][$estado] }}</span>
                </button>
            @endforeach
        </nav>

        <div class="sirex-glass-card grid gap-3 rounded-[14px] p-3 sm:grid-cols-[2fr_1fr]">
            <label class="relative block">
                <span class="sr-only">Buscar</span>
                <input type="search" wire:model.live.debounce.400ms="texto" placeholder="Apellido, nombre o legajo"
                    class="w-full rounded-lg border border-ipv-blue/20 bg-white/80 px-3 py-2 text-sm text-ipv-ink focus:border-ipv-blue focus:outline-none focus:ring-2 focus:ring-ipv-blue/30 dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark" />
            </label>
            <x-rrhh.select etiqueta="Estado" wire:model.live="estado" :opciones="['pendientes' => 'Pendientes', 'revisadas' => 'Revisadas']" />
        </div>

        <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">SiRex muestra el dato del SCO. Marcar como revisado no cambia ningún dato en el SCO ni en mitiv.</p>

        <div class="sirex-glass-card overflow-hidden rounded-[14px]">
            {{-- Tabla en escritorio, tarjetas en celular --}}
            <table class="hidden w-full text-sm md:table">
                <thead class="bg-black/[0.02] text-left text-xs text-ipv-ink/55 dark:bg-white/[0.03] dark:text-ipv-ink-dark/55">
                    <tr>
                        <th class="px-4 py-2 font-medium">Legajo</th>
                        <th class="px-4 py-2 font-medium">Apellido y nombre</th>
                        <th class="px-4 py-2 font-medium">SCO</th>
                        <th class="px-4 py-2 font-medium">mitiv</th>
                        <th class="px-4 py-2 font-medium"><span class="sr-only">Revisión</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ipv-blue/10 dark:divide-white/10">
                    @forelse ($diferencias as $d)
                        <tr wire:key="dif-{{ $d->clave }}" class="align-top hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-2 text-ipv-ink/70 dark:text-ipv-ink-dark/70">{{ ltrim($d->situacion.'-'.$d->legajo, '-') }}</td>
                            <td class="px-4 py-2 font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $d->nombre }}</td>
                            <td class="px-4 py-2 text-ipv-ink dark:text-ipv-ink-dark">{{ $d->valorSco ?? '—' }}</td>
                            <td class="px-4 py-2 text-ipv-ink dark:text-ipv-ink-dark">{{ $d->valorMitiv ?? '—' }}</td>
                            <td class="px-4 py-2">@include('livewire.personal.partials.revision', ['lugar' => 'tabla'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-vacio icono="persona">No hay diferencias {{ $estado }} con esos filtros.</x-vacio></td></tr>
                    @endforelse
                </tbody>
            </table>
            <ul class="divide-y divide-ipv-blue/10 md:hidden dark:divide-white/10">
                @forelse ($diferencias as $d)
                    <li wire:key="dif-m-{{ $d->clave }}" class="space-y-2 px-4 py-3 text-sm">
                        <p class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $d->nombre }}
                            <span class="block text-xs font-normal text-ipv-ink/60 dark:text-ipv-ink-dark/60">Legajo {{ ltrim($d->situacion.'-'.$d->legajo, '-') }}</span>
                        </p>
                        <dl class="grid grid-cols-2 gap-2 text-ipv-ink dark:text-ipv-ink-dark">
                            <div class="min-w-0"><dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">SCO</dt><dd class="break-words">{{ $d->valorSco ?? '—' }}</dd></div>
                            <div class="min-w-0"><dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">mitiv</dt><dd class="break-words">{{ $d->valorMitiv ?? '—' }}</dd></div>
                        </dl>
                        @include('livewire.personal.partials.revision', ['lugar' => 'tarjeta'])
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">No hay diferencias {{ $estado }} con esos filtros.</li>
                @endforelse
            </ul>
        </div>

        {{ $diferencias->links() }}
    @endif
</div>
