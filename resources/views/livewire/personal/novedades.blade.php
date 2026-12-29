<div class="space-y-4">
    <div>
        <x-rrhh.encabezado titulo="Novedades de haberes" />
        <x-personal.fecha-datos />
    </div>

    <div class="sirex-glass-card grid gap-3 rounded-[14px] p-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="flex items-center gap-1 sm:col-span-2">
            <button type="button" wire:click="mover(-1)" aria-label="Mes anterior" class="shrink-0 rounded-lg px-3 py-2 text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5">‹</button>
            <div class="min-w-0 flex-1"><x-rrhh.select etiqueta="Mes" wire:model.live="mes" vacio="Todo el año" :opciones="$meses" /></div>
            <div class="w-24"><x-personal.campo etiqueta="Año" inputmode="numeric" maxlength="4" wire:model.live.debounce.700ms="anio" /></div>
            <button type="button" wire:click="mover(1)" aria-label="Mes siguiente" class="shrink-0 rounded-lg px-3 py-2 text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5">›</button>
        </div>
        <div class="sm:col-span-2"><x-personal.campo etiqueta="Persona" type="search" wire:model.live.debounce.400ms="texto" placeholder="Apellido, nombre o legajo" /></div>
        <x-rrhh.select etiqueta="Tipo" wire:model.live="tipo" vacio="Retenciones y asignaciones" :opciones="$tipos" />
        <x-rrhh.select etiqueta="Situación laboral" wire:model.live="situacion" vacio="Toda situación" :opciones="$situaciones" />
        <x-personal.campo etiqueta="Código" type="search" inputmode="numeric" wire:model.live.debounce.400ms="codigo" placeholder="Código" />
        <button type="button" wire:click="limpiar" class="rounded-lg border border-ipv-blue/20 px-3 py-2 text-sm text-ipv-ink/70 hover:bg-black/[0.03] dark:border-white/15 dark:text-ipv-ink-dark/70">Limpiar</button>
    </div>

    <dl class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
        @foreach ($totales as $clave => [$cantidad, $importe])
            <div>
                <dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $tipos[$clave] ?? 'Códigos que no están en la tabla' }} ({{ number_format($cantidad, 0, ',', '.') }})</dt>
                <dd class="text-base font-semibold tabular-nums text-ipv-ink dark:text-ipv-ink-dark">$ {{ number_format($importe, 2, ',', '.') }}</dd>
            </div>
        @endforeach
    </dl>

    <x-personal.tabla :columnas="$tabla['columnas']" :filas="$tabla['filas']" vacio="No hay novedades con esos filtros." />

    {{ $pagina->links() }}
</div>
