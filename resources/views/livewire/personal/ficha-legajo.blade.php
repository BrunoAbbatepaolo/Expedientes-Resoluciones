<div class="space-y-5">
    <div>
        <a href="{{ route('personal.legajos') }}" wire:navigate class="text-xs text-ipv-blue hover:underline dark:text-sky-300">‹ Legajos</a>
        <h1 class="mt-1 text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $e->nombre ?? 'Sin nombre' }}</h1>
        <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
            Legajo {{ $e->situacion }}-{{ $e->legajo }} · {{ $oficina ?: 'Sin oficina' }}
            @if ($e->estado === 'pasivo') · <span class="font-medium text-ipv-magenta dark:text-ipv-magenta-light">Pasivo</span> @endif
        </p>
        <x-personal.fecha-datos />
        @if ($otro)
            <p class="mt-1 text-sm text-ipv-ink dark:text-ipv-ink-dark">
                También figura como {{ $otro->estado }} en el SCO:
                <a href="{{ route('personal.legajos.ficha', $otro->id) }}" wire:navigate class="text-ipv-blue hover:underline dark:text-sky-300">ver esa ficha</a>
            </p>
        @endif
    </div>

    <x-personal.pestanias :opciones="$pestanias" :activa="$pestania" propiedad="pestania" etiqueta="Secciones del legajo" />

    @isset($campos)
        <section class="sirex-glass-card rounded-[14px] p-4">
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($campos as $etiqueta => $valor)
                    <div class="min-w-0">
                        <dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $etiqueta }}</dt>
                        <dd class="break-words text-ipv-ink dark:text-ipv-ink-dark">{{ $valor !== '' ? $valor : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @else
        @if ($pestania === 'novedades' && $anios !== [])
            <div class="w-32"><x-rrhh.select etiqueta="Año" wire:model.live="anio" :opciones="array_combine($anios, $anios)" /></div>
        @endif
        <x-personal.tabla :columnas="$tabla['columnas']" :filas="$tabla['filas']" :vacio="$pestania === 'familia' ? 'Sin familiares cargados.' : 'Sin novedades cargadas.'" />
    @endisset
</div>
