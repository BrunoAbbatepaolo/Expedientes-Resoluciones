{{-- Mismo formato que la planilla de mitiv: A4 apaisado, ordenada por destino, fecha y hora, con columna para la firma de quien recibe. --}}
@php
    $horaDesde ??= null;
    $horaHasta ??= null;
    $dia = fn (string $f) => \Carbon\Carbon::parse($f)->format('d/m/Y');
    $periodo = match (true) {
        $horaDesde === null && $horaHasta === null => $desde === $hasta ? $dia($desde) : $dia($desde).' al '.$dia($hasta),
        $desde === $hasta => $dia($desde).' de '.($horaDesde ?? '00:00').' a '.($horaHasta ?? '23:59').' hs',
        default => 'Desde '.$dia($desde).' '.($horaDesde ?? '00:00').' hasta '.$dia($hasta).' '.($horaHasta ?? '23:59').' hs',
    };
@endphp
<x-documento titulo="Pases emitidos" tipo="Informe" orientacion="landscape"
    :subtitulo="($origen ? 'Oficina origen: '.$origen->nombre : 'Todas las oficinas de origen').' · '.$periodo">
    <style>
        .planilla td { vertical-align: top; }
        .planilla tbody tr { height: 11mm; }
        .planilla .firma { width: 30mm; }
        .planilla .asunto { width: 26%; }
        .planilla .nro { white-space: nowrap; }
    </style>
    <table class="planilla">
        <thead><tr><th>Origen</th><th>Fecha</th><th>Hora</th><th>Nro. expediente</th><th class="asunto">Asunto</th><th>Destino</th><th>Realizado por</th><th>Área</th><th class="firma">Firma</th></tr></thead>
        <tbody>
            @forelse ($filas->sortBy(fn ($f) => [$f->destino ?? '', $f->fecha_hora])->values() as $f)
                @php($momento = \Carbon\Carbon::parse($f->fecha_hora))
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
</x-documento>
