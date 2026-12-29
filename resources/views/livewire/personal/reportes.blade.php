<div class="space-y-5">
    <div>
        <x-rrhh.encabezado titulo="Reportes de Personal" :subtitulo="$puedeCsv ? 'Se abren en otra pestaña, listos para imprimir o guardar como PDF. También se bajan en Excel (CSV).' : 'Se abren en otra pestaña, listos para imprimir o guardar como PDF.'" />
        <x-personal.fecha-datos />
    </div>

    @if ($reporte === null)
        @foreach ($catalogo as $categoria => $reportes)
            <section>
                <h2 class="mb-2 font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $categoria }}</h2>
                <ul class="sirex-glass-card divide-y divide-ipv-blue/10 overflow-hidden rounded-[14px] dark:divide-white/10">
                    @foreach ($reportes as $r)
                        <li wire:key="rep-{{ $r->clave }}">
                            <button type="button" wire:click="elegir('{{ $r->clave }}')" class="block w-full px-4 py-3 text-left hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                                <span class="block text-sm font-medium text-ipv-ink dark:text-ipv-ink-dark">{{ $r->titulo }}</span>
                                <span class="block text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $r->descripcion }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @else
        <section class="sirex-glass-card space-y-4 rounded-[14px] p-4" wire:key="opciones-{{ $clave }}">
            <div>
                <button type="button" wire:click="elegir('')" class="text-xs text-ipv-blue hover:underline dark:text-sky-300">‹ Todos los reportes</button>
                <h2 class="mt-1 text-lg font-semibold text-ipv-ink dark:text-ipv-ink-dark">{{ $reporte->titulo }}</h2>
                <p class="text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $reporte->descripcion }}</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($reporte->filtros as $filtro)
                    @php([$etiqueta, $tipo] = App\Services\Personal\Reportes\Filtros::DEFINICIONES[$filtro])
                    <div wire:key="filtro-{{ $filtro }}">
                        @if ($tipo === 'lista')
                            <p class="mb-1 text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60" aria-hidden="true">{{ $etiqueta }}</p>
                            <x-rrhh.select :etiqueta="$etiqueta" wire:model.live="filtros.{{ $filtro }}" vacio="Todos" :opciones="App\Services\Personal\Reportes\Filtros::opciones($filtro)" />
                        @else
                            <x-personal.campo :etiqueta="$etiqueta" visible :type="$tipo === 'fecha' ? 'date' : 'text'" :inputmode="$tipo === 'numero' ? 'numeric' : null" wire:model.live.debounce.400ms="filtros.{{ $filtro }}" />
                        @endif
                    </div>
                @endforeach
                <div>
                    <p class="mb-1 text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60" aria-hidden="true">Ordenar por</p>
                    <x-rrhh.select etiqueta="Ordenar por" wire:model.live="orden" :opciones="$reporte->ordenes" />
                </div>
                @if ($reporte->agrupaciones !== [])
                    <div>
                        <p class="mb-1 text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60" aria-hidden="true">Agrupar por</p>
                        <x-rrhh.select etiqueta="Agrupar por" wire:model.live="agrupar" vacio="Sin agrupar" :opciones="$reporte->agrupaciones" />
                    </div>
                @endif
            </div>

            <details>
                <summary class="cursor-pointer text-sm text-ipv-blue dark:text-sky-300">Elegir columnas ({{ count($columnas) }})</summary>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($disponibles as $columna => $texto)
                        <label wire:key="col-{{ $columna }}" class="flex items-center gap-2 text-sm text-ipv-ink dark:text-ipv-ink-dark">
                            <input type="checkbox" wire:model.live="columnas" value="{{ $columna }}" class="rounded border-ipv-blue/30"> {{ $texto }}
                        </label>
                    @endforeach
                </div>
            </details>

            @if ($error)
                <p role="alert" class="text-sm text-ipv-magenta dark:text-ipv-magenta-light">{{ $error }}</p>
            @else
                <div class="flex flex-wrap gap-2">
                    <a href="{{ $url }}" target="_blank" class="sirex-btn inline-flex rounded-lg bg-ipv-blue px-4 py-1.5 text-sm font-medium text-white">Ver / imprimir</a>
                    @if ($puedeCsv)
                        <a href="{{ $url.(str_contains($url, '?') ? '&' : '?') }}formato=csv" class="inline-flex rounded-lg border border-ipv-blue/20 px-4 py-1.5 text-sm font-medium text-ipv-blue dark:border-white/15 dark:text-sky-300">Excel (CSV)</a>
                    @endif
                </div>
            @endif
        </section>
    @endif
</div>
