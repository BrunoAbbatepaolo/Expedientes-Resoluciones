<div class="space-y-4">
    <div>
        <x-rrhh.encabezado titulo="Legajos" />
        <x-personal.fecha-datos />
    </div>

    <div class="sirex-glass-card grid gap-3 rounded-[14px] p-3 sm:grid-cols-2 xl:grid-cols-[2fr_1.5fr_1fr_1fr_auto]">
        <x-personal.campo etiqueta="Buscar" type="search" wire:model.live.debounce.400ms="texto" placeholder="Apellido, nombre, legajo, DNI o CUIL" />
        <x-rrhh.select etiqueta="Oficina" wire:model.live="oficina" vacio="Todas las oficinas" :opciones="$oficinas" />
        <x-rrhh.select etiqueta="Situación laboral" wire:model.live="situacion" vacio="Toda situación" :opciones="$situaciones" />
        <x-rrhh.select etiqueta="Estado" wire:model.live="estado" :opciones="App\Livewire\Personal\Legajos::ESTADOS" />
        <button type="button" wire:click="limpiar" class="rounded-lg border border-ipv-blue/20 px-3 py-2 text-sm text-ipv-ink/70 hover:bg-black/[0.03] dark:border-white/15 dark:text-ipv-ink-dark/70">Limpiar</button>
    </div>

    <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ number_format($empleados->total(), 0, ',', '.') }} {{ $empleados->total() === 1 ? 'legajo' : 'legajos' }}</p>

    <div class="sirex-glass-card overflow-hidden rounded-[14px]">
        {{-- Tabla en escritorio, tarjetas en celular --}}
        <table class="hidden w-full text-sm md:table">
            <thead class="bg-black/[0.02] text-left text-xs text-ipv-ink/55 dark:bg-white/[0.03] dark:text-ipv-ink-dark/55">
                <tr>
                    @foreach (['Legajo', 'Apellido y nombre', 'Oficina', 'Situación', 'Categoría'] as $columna)
                        <th class="px-4 py-2 font-medium">{{ $columna }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-ipv-blue/10 text-ipv-ink/70 dark:divide-white/10 dark:text-ipv-ink-dark/70">
                @forelse ($empleados as $e)
                    <tr wire:key="leg-{{ $e->id }}" class="hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                        <td class="whitespace-nowrap px-4 py-2">{{ $e->situacion }}-{{ $e->legajo }}</td>
                        <td class="px-4 py-2">
                            <a href="{{ route('personal.legajos.ficha', $e->id) }}" wire:navigate class="font-medium text-ipv-ink hover:text-ipv-blue hover:underline dark:text-ipv-ink-dark">{{ $e->nombre ?? 'Sin nombre' }}</a>
                            @if ($e->estado === 'pasivo') <span class="ml-1 text-xs text-ipv-magenta dark:text-ipv-magenta-light">pasivo</span> @endif
                        </td>
                        <td class="px-4 py-2">{{ $contexto->oficina($e->oficina) }}</td>
                        <td class="px-4 py-2">{{ App\Services\Personal\Situaciones::nombre($e->situacion) }}</td>
                        <td class="px-4 py-2">{{ $e->categoria }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-vacio icono="persona">No hay legajos con esos filtros.</x-vacio></td></tr>
                @endforelse
            </tbody>
        </table>
        <ul class="divide-y divide-ipv-blue/10 md:hidden dark:divide-white/10">
            @forelse ($empleados as $e)
                <li wire:key="leg-m-{{ $e->id }}">
                    <a href="{{ route('personal.legajos.ficha', $e->id) }}" wire:navigate class="block px-4 py-3">
                        <p class="font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $e->nombre ?? 'Sin nombre' }}</p>
                        <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $e->situacion }}-{{ $e->legajo }} · {{ $contexto->oficina($e->oficina) ?: 'Sin oficina' }}{{ $e->estado === 'pasivo' ? ' · Pasivo' : '' }}</p>
                    </a>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">No hay legajos con esos filtros.</li>
            @endforelse
        </ul>
    </div>

    {{ $empleados->links() }}
</div>
