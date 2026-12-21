{{-- Mismo formato que la planilla de mitiv: A4 apaisado, ordenada por destino, fecha y hora, con columna para la firma de quien recibe. --}}
@php
    $horaDesde ??= null;
    $horaHasta ??= null;
    $porDestino ??= false;
    $dia = fn (string $f) => \Carbon\Carbon::parse($f)->format('d/m/Y');
    $periodo = match (true) {
        $horaDesde === null && $horaHasta === null => $desde === $hasta ? $dia($desde) : $dia($desde).' al '.$dia($hasta),
        $desde === $hasta => $dia($desde).' de '.($horaDesde ?? '00:00').' a '.($horaHasta ?? '23:59').' hs',
        default => 'Desde '.$dia($desde).' '.($horaDesde ?? '00:00').' hasta '.$dia($hasta).' '.($horaHasta ?? '23:59').' hs',
    };
    $ordenadas = $filas->sortBy(fn ($f) => [$f->destino ?? '', $f->fecha_hora])->values();
    $grupos = $porDestino ? $ordenadas->groupBy(fn ($f) => $f->destino ?? 'Sin especificar') : collect();
@endphp
<x-documento titulo="Pases emitidos" tipo="Informe" orientacion="landscape"
    :subtitulo="($origen ? 'Oficina origen: '.$origen->nombre : 'Todas las oficinas de origen').' · '.$periodo">
    <style>
        .planilla td { vertical-align: top; }
        .planilla tbody tr { height: 11mm; }
        .planilla .firma { width: 30mm; }
        .planilla .asunto { width: 26%; }
        .planilla .nro { white-space: nowrap; }
        @if ($porDestino)
            .grupo-destino { break-after: page; page-break-after: always; }
            .grupo-destino:last-of-type { break-after: auto; page-break-after: auto; }
            .grupo-destino + .grupo-destino { margin-top: 10mm; padding-top: 8mm; border-top: 2px dashed var(--linea); }
            .grupo-destino-cabecera { display: flex; align-items: baseline; justify-content: space-between; gap: 8mm; margin-bottom: 2.5mm; }
            .grupo-destino-cabecera h2 { margin: 0; }
            .grupo-destino-conteo { font-size: 10px; color: var(--suave); white-space: nowrap; }
            .grupo-destino .firmas { margin-top: 12mm; }
            @media print { .grupo-destino + .grupo-destino { margin-top: 0; padding-top: 0; border-top: 0; } }
        @endif
    </style>
    @if ($porDestino && $grupos->isNotEmpty())
        @foreach ($grupos as $destino => $filasDestino)
            <section class="grupo-destino">
                <div class="grupo-destino-cabecera">
                    <h2>Destino: {{ $destino }}</h2>
                    <span class="grupo-destino-conteo">{{ number_format($filasDestino->count(), 0, ',', '.') }} {{ $filasDestino->count() === 1 ? 'pase' : 'pases' }}</span>
                </div>
                <table class="planilla">
                    <thead><tr><th>Origen</th><th>Fecha</th><th>Hora</th><th>Nro. expediente</th><th class="asunto">Asunto</th><th>Destino</th><th>Realizado por</th><th>Área</th><th class="firma">Firma</th></tr></thead>
                    <tbody>
                        @foreach ($filasDestino as $f)
                            @php $momento = \Carbon\Carbon::parse($f->fecha_hora); @endphp
                            <tr>
                                <td>{{ $f->origen }}</td>
                                <td>{{ $momento->format('d/m/Y') }}</td>
                                <td>{{ $momento->format('H:i') }}</td>
                                <td class="nro">{{ $f->numero }}</td>
                                <td>{{ $f->asunto }}</td>
                                <td>{{ $f->destino ?? 'Sin especificar' }}</td>
                                <td>{{ trim(($f->apellido ?? '').' '.($f->nombre_empleado ?? '')) ?: '—' }}</td>
                                <td>{{ $f->area ?? '—' }}</td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="nota">{{ number_format($filasDestino->count(), 0, ',', '.') }} {{ $filasDestino->count() === 1 ? 'pase' : 'pases' }} a {{ $destino }}. No incluye el alta de los expedientes.@if ($truncado) La lista quedó cortada por exceso de pases: achicá el período.@endif</p>
                <div class="firmas">
                    <div>Entregó ({{ $origen ? $origen->nombre : 'Oficina origen' }})</div>
                    <div>Recibió ({{ $destino }}) — Firma, aclaración y fecha</div>
                </div>
            </section>
        @endforeach
    @else
        <table class="planilla">
            <thead><tr><th>Origen</th><th>Fecha</th><th>Hora</th><th>Nro. expediente</th><th class="asunto">Asunto</th><th>Destino</th><th>Realizado por</th><th>Área</th><th class="firma">Firma</th></tr></thead>
            <tbody>
                @forelse ($ordenadas as $f)
                    @php $momento = \Carbon\Carbon::parse($f->fecha_hora); @endphp
                    <tr>
                        <td>{{ $f->origen }}</td>
                        <td>{{ $momento->format('d/m/Y') }}</td>
                        <td>{{ $momento->format('H:i') }}</td>
                        <td class="nro">{{ $f->numero }}</td>
                        <td>{{ $f->asunto }}</td>
                        <td>{{ $f->destino ?? 'Sin especificar' }}</td>
                        <td>{{ trim(($f->apellido ?? '').' '.($f->nombre_empleado ?? '')) ?: '—' }}</td>
                        <td>{{ $f->area ?? '—' }}</td>
                        <td></td>
                    </tr>
                @empty
                    <tr><td colspan="9">No hubo pases en el período.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="nota">{{ number_format($filas->count(), 0, ',', '.') }} {{ $filas->count() === 1 ? 'pase' : 'pases' }}. No incluye el alta de los expedientes.@if ($truncado) La lista quedó cortada por exceso de pases: achicá el período.@endif</p>
    @endif
</x-documento>
