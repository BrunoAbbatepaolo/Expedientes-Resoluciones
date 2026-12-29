@use('App\Services\Personal\Reportes\Columnas')
<x-documento :titulo="$titulo" tipo="Reporte" :subtitulo="$subtitulo" dependencia="Personal" :orientacion="count($columnas) > 6 ? 'landscape' : 'portrait'">
    <p class="nota">
        {{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? 'registro' : 'registros' }}@if ($conFecha) · Calculado al {{ $referencia->format('d/m/Y') }}@endif
        @if ($truncado) · <strong>Se muestran los primeros 5.000. El Excel (CSV) los trae todos.</strong> @endif
    </p>

    @forelse ($grupos as $grupo)
        @if ($grupo['titulo'] !== null)
            <h2>{{ $grupo['titulo'] }}</h2>
        @endif
        <table>
            <thead><tr>@foreach ($columnas as $columna)<th>{{ $columna }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($grupo['filas'] as $fila)
                    <tr>@foreach ($fila as $valor)<td @if (is_float($valor)) style="text-align: right" @endif>{{ Columnas::mostrar($valor) }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
        @if ($grupo['titulo'] !== null)
            @foreach (array_filter($grupo['sumas']) as $columna => $suma)
                <p class="nota">Total {{ mb_strtolower($columnas[$columna]) }}: <strong>{{ Columnas::mostrar($suma) }}</strong></p>
            @endforeach
        @endif
    @empty
        <p>Sin datos para estos filtros.</p>
    @endforelse

    @foreach (array_filter($sumas) as $columna => $suma)
        <p class="destacado">Total general de {{ mb_strtolower($columnas[$columna]) }}: <strong>{{ Columnas::mostrar($suma) }}</strong></p>
    @endforeach

    <x-personal.fecha-datos />
</x-documento>
