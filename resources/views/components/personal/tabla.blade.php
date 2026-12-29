{{-- Listado de solo lectura: tabla en escritorio, tarjetas en celular. Los datos salen de Columnas::tabla(). --}}
@props(['columnas', 'filas', 'vacio' => 'No hay datos con esos filtros.'])
@use('App\Services\Personal\Reportes\Columnas')

<div class="sirex-glass-card overflow-hidden rounded-[14px]">
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-sm">
            <thead class="bg-black/[0.02] text-left text-xs text-ipv-ink/55 dark:bg-white/[0.03] dark:text-ipv-ink-dark/55">
                <tr>
                    @foreach ($columnas as $columna)
                        <th class="whitespace-nowrap px-4 py-2 font-medium">{{ $columna }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-ipv-blue/10 text-ipv-ink dark:divide-white/10 dark:text-ipv-ink-dark">
                @forelse ($filas as $fila)
                    <tr class="align-top hover:bg-black/[0.02] dark:hover:bg-white/[0.03]">
                        @foreach ($fila as $valor)
                            <td @class(['px-4 py-2', 'whitespace-nowrap text-right tabular-nums' => is_float($valor)])>{{ Columnas::mostrar($valor) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columnas) }}"><x-vacio>{{ $vacio }}</x-vacio></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <ul class="divide-y divide-ipv-blue/10 md:hidden dark:divide-white/10">
        @forelse ($filas as $fila)
            <li class="px-4 py-3">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm text-ipv-ink dark:text-ipv-ink-dark">
                    @foreach ($fila as $i => $valor)
                        @if (Columnas::mostrar($valor) !== '')
                            <div class="min-w-0"><dt class="text-xs text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $columnas[$i] }}</dt><dd class="break-words">{{ Columnas::mostrar($valor) }}</dd></div>
                        @endif
                    @endforeach
                </dl>
            </li>
        @empty
            <li class="px-4 py-6 text-center text-sm text-ipv-ink/60 dark:text-ipv-ink-dark/60">{{ $vacio }}</li>
        @endforelse
    </ul>
</div>
