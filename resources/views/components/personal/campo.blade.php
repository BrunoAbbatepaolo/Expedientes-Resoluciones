{{-- Campo de filtro con la etiqueta a la vista o solo para lectores de pantalla. --}}
@props(['etiqueta', 'visible' => false])

<label class="block">
    <span @class(['sr-only' => ! $visible, 'mb-1 block text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60' => $visible])>{{ $etiqueta }}</span>
    <input {{ $attributes->merge(['type' => 'text', 'class' => 'w-full rounded-lg border border-ipv-blue/20 bg-white/80 px-3 py-2 text-sm text-ipv-ink focus:border-ipv-blue focus:outline-none focus:ring-2 focus:ring-ipv-blue/30 dark:border-white/15 dark:bg-white/[0.06] dark:text-ipv-ink-dark']) }} />
</label>
