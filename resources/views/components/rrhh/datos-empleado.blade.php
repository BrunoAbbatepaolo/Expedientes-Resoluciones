{{-- Datos del legajo agrupados por nivel (ver App\Services\Rrhh\CamposLegajo). Los personales y sensibles
     arrancan ocultos y se muestran con el ojo de cada grupo. --}}
@props(['empleado', 'nivel'])

<div {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @foreach (\App\Services\Rrhh\CamposLegajo::grupos($empleado, $nivel) as $grupo)
        <div x-data="{ ver: @js(! $grupo['oculto']) }">
            <h3 class="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                {{ $grupo['titulo'] }}
                @if ($grupo['sensible'])
                    <span class="rounded bg-ipv-magenta/10 px-1.5 py-0.5 text-xs font-semibold normal-case tracking-normal text-ipv-magenta dark:text-ipv-magenta-light">confidencial</span>
                @endif
                @if ($grupo['oculto'])
                    <button type="button" x-on:click="ver = ! ver" :aria-pressed="ver.toString()"
                        :aria-label="ver ? 'Ocultar datos {{ mb_strtolower($grupo['titulo']) }}' : 'Mostrar datos {{ mb_strtolower($grupo['titulo']) }}'"
                        :title="ver ? 'Ocultar' : 'Mostrar'"
                        class="ml-auto inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold normal-case tracking-normal text-ipv-blue transition hover:bg-ipv-blue/[0.08] dark:text-ipv-blue-light dark:hover:bg-white/[0.06]">
                        <svg x-show="! ver" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" /><circle cx="12" cy="12" r="3" /></svg>
                        <svg x-show="ver" x-cloak class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0112 19c-6.5 0-10-7-10-7a18.5 18.5 0 015.06-5.94M9.9 4.24A9.1 9.1 0 0112 4c6.5 0 10 7 10 7a18.5 18.5 0 01-2.16 3.19M14.12 14.12a3 3 0 11-4.24-4.24M1 1l22 22" /></svg>
                        <span x-text="ver ? 'Ocultar' : 'Mostrar'">Mostrar</span>
                    </button>
                @endif
            </h3>
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($grupo['campos'] as $etiqueta => $valor)
                    <div>
                        <dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $etiqueta }}</dt>
                        @if ($grupo['oculto'] && $valor !== null)
                            <dd class="text-ipv-ink dark:text-ipv-ink-dark">
                                <span x-show="ver" x-cloak>{{ $valor }}</span>
                                <span x-show="! ver" class="tracking-widest text-ipv-ink/50 dark:text-ipv-ink-dark/50">••••••<span class="sr-only">(oculto)</span></span>
                            </dd>
                        @else
                            <dd class="text-ipv-ink dark:text-ipv-ink-dark">{{ $valor ?? '—' }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        </div>
    @endforeach
</div>
