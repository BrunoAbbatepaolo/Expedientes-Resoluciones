{{-- Vacaciones del período en curso ($v: ver Contracts\Licencias::vacaciones()). --}}
@props(['v', 'detalle' => false, 'quitable' => false])

<div {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <div class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="rounded-lg bg-black/[0.03] px-3 py-2 dark:bg-white/5">
            <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">Corresponden {{ $v->periodo }}</p>
            <p class="text-lg font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $v->corresponden }}</p>
            @if (! empty($v->contratado))
                <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">contratado: otorgados por resolución</p>
            @else
                <p class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $v->antiguedad }} {{ $v->antiguedad === 1 ? 'año' : 'años' }} de antigüedad</p>
            @endif
        </div>
        <div class="rounded-lg bg-black/[0.03] px-3 py-2 dark:bg-white/5">
            <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">Tomadas</p>
            <p class="text-lg font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $v->tomadas }}</p>
        </div>
        <div class="rounded-lg bg-black/[0.03] px-3 py-2 dark:bg-white/5">
            <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">Anticipadas</p>
            <p class="text-lg font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $v->anticipadas }}</p>
        </div>
        <div class="rounded-lg px-3 py-2 {{ $v->pendientes < 0 ? 'bg-ipv-magenta/10' : 'bg-emerald-500/10' }}">
            <p class="text-xs text-ipv-ink/55 dark:text-ipv-ink-dark/55">Pendientes</p>
            <p class="text-lg font-semibold {{ $v->pendientes < 0 ? 'text-ipv-magenta' : 'text-emerald-800 dark:text-emerald-300' }}">{{ $v->pendientes }}</p>
            @if ($v->pendientes < 0)<p class="text-[11px] text-ipv-magenta">excedido</p>@endif
        </div>
    </div>
    <p class="text-xs text-ipv-ink/50 dark:text-ipv-ink-dark/50">Días hábiles. Las vacaciones del período {{ $v->periodo }} se toman durante {{ $v->periodo + (int) config('sirex.rrhh_vacaciones_desfase') }} y vencen al terminar ese año.</p>

    @if ($detalle && ! empty($v->contratado))
        <div class="rounded-lg border border-ipv-blue/15 px-3 py-2 text-sm dark:border-white/10">
            <p class="text-xs font-semibold text-ipv-ink/65 dark:text-ipv-ink-dark/65">Días otorgados por resolución (período {{ $v->periodo }})</p>
            <ul class="mt-1 divide-y divide-ipv-blue/10 dark:divide-white/10">
                @forelse ($v->otorgadas as $o)
                    <li wire:key="otorgada-{{ $o->id }}" class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                        <span class="text-ipv-ink dark:text-ipv-ink-dark">{{ $o->dias }} días · Res. {{ $o->resolucion }}@if ($o->observacion) <span class="text-ipv-ink/60 dark:text-ipv-ink-dark/60">· {{ $o->observacion }}</span>@endif</span>
                        @if ($quitable)
                            <button type="button" wire:click="quitarOtorgada({{ $o->id }})" data-confirmar="¿Quitar estos {{ $o->dias }} días?" data-confirmar-texto="Queda registrado en la auditoría." data-confirmar-boton="Quitar" data-confirmar-tono="peligro"
                                class="text-xs font-semibold text-ipv-magenta hover:underline dark:text-ipv-magenta-light">Quitar</button>
                        @endif
                    </li>
                @empty
                    <li class="py-1.5 text-ipv-ink/60 dark:text-ipv-ink-dark/60">Sin días otorgados: los contratados no tienen vacaciones por antigüedad.</li>
                @endforelse
            </ul>
        </div>
    @endif

    @if ($detalle && $v->detalle->isNotEmpty())
        <ul class="divide-y divide-ipv-blue/10 text-sm dark:divide-white/10">
            @foreach ($v->detalle as $a)
                <li wire:key="vac-{{ $a->id }}" class="flex flex-wrap justify-between gap-2 py-1.5">
                    <span class="text-ipv-ink dark:text-ipv-ink-dark">{{ $a->tipo->descripcion ?? 'Vacaciones' }}</span>
                    <span class="text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $a->desde->format('d/m/Y') }} – {{ $a->hasta->format('d/m/Y') }} · {{ $a->dias_habiles }} hábiles</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
