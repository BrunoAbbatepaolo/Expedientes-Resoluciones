{{-- Revisión de una diferencia: quién la miró, o el botón para marcarla (con nota opcional). --}}
@if ($d->revision)
    <div class="text-xs text-ipv-ink/70 dark:text-ipv-ink-dark/70">
        @if ($d->revision->nota)
            <p class="break-words text-sm text-ipv-ink dark:text-ipv-ink-dark">{{ $d->revision->nota }}</p>
        @endif
        <p>{{ $d->revision->user?->name ?? 'Usuario eliminado' }}, {{ $d->revision->updated_at?->format('d/m/Y') }}</p>
        @if ($puedeEditar)
            <button type="button" wire:click="deshacer(@js($d->clave))" class="mt-1 py-1 text-ipv-blue hover:underline dark:text-ipv-ink-dark">Volver a pendientes</button>
        @endif
    </div>
@elseif ($puedeEditar && $revisando === $d->clave)
    <form wire:submit="revisar(@js($d->clave), @js($d->huella()))" class="space-y-2">
        <label class="block">
            <span class="text-xs text-ipv-ink/70 dark:text-ipv-ink-dark/70">Nota (opcional)</span>
            <input type="text" wire:model="nota" maxlength="255" id="nota-{{ $lugar }}"
                class="mt-1 w-full rounded-lg border border-ipv-blue/20 bg-white/80 px-3 py-1.5 text-sm text-ipv-ink focus:border-ipv-blue focus:outline-none focus:ring-2 focus:ring-ipv-blue/30 dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark" />
        </label>
        @error('nota') <p class="text-xs text-ipv-magenta dark:text-ipv-magenta-light">{{ $message }}</p> @enderror
        <div class="flex flex-wrap gap-2">
            <button type="submit" wire:loading.attr="disabled" class="sirex-btn rounded-lg bg-ipv-blue px-3 py-1.5 text-sm font-medium text-white">Guardar</button>
            <button type="button" wire:click="cerrarNota" class="rounded-lg px-3 py-1.5 text-sm text-ipv-ink/70 hover:bg-black/[0.04] dark:text-ipv-ink-dark/70 dark:hover:bg-white/5">Cancelar</button>
        </div>
    </form>
@elseif ($puedeEditar)
    <button type="button" wire:click="abrirNota(@js($d->clave))" class="whitespace-nowrap rounded-lg border border-ipv-blue/20 px-3 py-1.5 text-sm text-ipv-ink hover:bg-black/[0.03] dark:border-white/15 dark:text-ipv-ink-dark dark:hover:bg-white/5">Marcar revisado</button>
@endif
