<x-layouts.app :title="__('Dashboard')">
    <div class="w-full">
        <div class="container mx-auto max-w-7xl space-y-6 px-3 sm:px-4 lg:px-6">
            <header>
                <h1 class="text-2xl font-semibold text-ipv-ink dark:text-ipv-ink-dark">¡Hola, {{ Auth::user()->nombre }}!</h1>
                <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">
                    {{ Auth::user()->oficinaAsignada()?->nombre ?? 'Sistema Administrativo' }}
                    — {{ now()->locale('es')->translatedFormat('d \d\e F \d\e Y') }}
                </p>
            </header>

            {{-- Primero lo que hay que atender (sistema de expedientes del IPV); después el registro propio de SiRex. --}}
            <livewire:tablero-ipv />
            <livewire:dashboard-panel />
        </div>
    </div>
</x-layouts.app>
