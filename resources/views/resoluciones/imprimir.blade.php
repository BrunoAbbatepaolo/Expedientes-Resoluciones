{{-- Resolución lista para imprimir / "Guardar como PDF" (ver ImprimirResolucionController). La impresión se abre solo con el botón. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resolución {{ $resolucion->numero_resolucion ?: '' }} — Expte. {{ $resolucion->numero_exp }}</title>
    @php
        // Notas (Aplicar pagos, Reconocimiento): hoja .sheet de 1200px. Resoluciones: hojas de 900x1100px con márgenes propios.
        $esNota = $conPrototipo && str_contains($html, 'class="sheet"');
    @endphp
    <style>
        @page { size: A4 portrait; margin: {{ $conPrototipo && ! $esNota ? '0' : '10mm' }}; }
        html { background: #e5e8ec; }
        body { margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .acciones { position: fixed; top: 10px; right: 14px; display: flex; gap: 8px; z-index: 5; }
        .acciones button, .acciones a { font: 600 13px 'Segoe UI', Arial, sans-serif; background: #00519e; color: #fff; border: 0; border-radius: 8px; padding: 9px 16px; cursor: pointer; text-decoration: none; box-shadow: 0 1px 4px rgba(0, 0, 0, .25); }
        .acciones a { background: #fff; color: #00519e; }
        .hoja-imprimir { max-width: 1250px; margin: 56px auto 32px; }

        /* Pase a la oficina: recibir / marcar resuelta sin volver a la bandeja (no se imprime). */
        .pase { box-sizing: border-box; max-width: 900px; margin: 60px auto -40px; padding: 0 12px; font: 13px/1.45 'Segoe UI', Arial, sans-serif; color: #1f2937; }
        .pase-caja { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; padding: 14px 16px; border-radius: 14px; background: #fff; border: 1px solid rgba(0, 81, 158, .16); box-shadow: 0 10px 30px -12px rgba(0, 20, 40, .35); overflow: hidden; }
        .pase-caja::before { content: ''; position: absolute; inset: 0 0 auto 0; height: 3px; background: linear-gradient(90deg, #ffb81a, #00519e 70%); }
        .pase-icono { display: grid; place-items: center; flex: none; width: 40px; height: 40px; border-radius: 12px; background: rgba(0, 81, 158, .1); color: #00519e; }
        .pase-icono svg { width: 20px; height: 20px; }
        .pase-texto { flex: 1 1 260px; min-width: 0; }
        .pase-titulo { font-weight: 700; font-size: 14.5px; color: #003d7a; }
        .pase-detalle { color: rgba(31, 41, 55, .65); font-size: 12.5px; }
        .pase-botones { display: flex; flex-wrap: wrap; gap: 8px; }
        .pase-botones form { margin: 0; }
        .pase-botones button { font: 600 13px 'Segoe UI', Arial, sans-serif; border-radius: 8px; padding: 9px 14px; cursor: pointer; border: 1px solid rgba(0, 81, 158, .25); background: #fff; color: #00519e; transition: background-color .15s, transform .1s; }
        .pase-botones button:hover { background: rgba(0, 81, 158, .06); }
        .pase-botones button:active { transform: translateY(1px); }
        .pase-botones .principal { background: #00519e; border-color: #00519e; color: #fff; }
        .pase-botones .principal:hover { background: #003d7a; }
        .pase-botones .peligro { border-color: rgba(207, 41, 114, .4); color: #a8215d; }
        .pase-botones .peligro:hover { background: rgba(207, 41, 114, .07); }
        .pase-rechazo { flex: 1 0 100%; display: flex; flex-wrap: wrap; gap: 8px; padding-top: 10px; margin-top: 2px; border-top: 1px solid rgba(0, 81, 158, .12); }
        .pase-rechazo[hidden] { display: none; }
        .pase-rechazo input { flex: 1 1 240px; min-width: 0; font: 13px 'Segoe UI', Arial, sans-serif; padding: 8px 12px; border-radius: 8px; border: 1px solid rgba(207, 41, 114, .35); color: #1f2937; }
        .pase-rechazo button { font: 600 13px 'Segoe UI', Arial, sans-serif; border-radius: 8px; padding: 8px 14px; cursor: pointer; border: 1px solid #cf2972; background: #cf2972; color: #fff; }
        .pase-rechazo button:hover { background: #a8215d; border-color: #a8215d; }
        .pase-aviso { margin-top: 10px; padding: 9px 14px; border-radius: 10px; font-weight: 600; font-size: 13px; }
        .pase-aviso.ok { background: #e7f6ee; color: #146c43; border: 1px solid #b7e2c8; }
        .pase-aviso.error { background: #fdecf3; color: #a3195b; border: 1px solid #f5c2d8; }
        @media (max-width: 640px) { .pase-botones, .pase-botones form, .pase-botones button { width: 100%; } }
        .libre { width: 210mm; max-width: 100%; margin: 56px auto 32px; background: #fff; padding: 18mm 18mm; box-shadow: 0 2px 14px rgba(0, 0, 0, .18); font: 14px/1.5 'Times New Roman', Times, serif; text-align: justify; }
        .libre img { display: inline-block; }
        @media print {
            html { background: #fff; }
            .acciones, .pase { display: none; }
            .hoja-imprimir, .libre { margin: 0; max-width: none; width: auto; box-shadow: none; }
            .libre { padding: 0; }
            .documento-resolucion { background: #fff !important; }
            .documento-resolucion .firmas { break-inside: avoid; }
@if ($esNota)
            /* La .sheet está pensada para 1200px: se mantiene el armado de escritorio en el ancho de la hoja. */
            .documento-resolucion { padding: 0 !important; }
            .documento-resolucion .sheet { width: 100% !important; border: 0 !important; box-shadow: none !important; }
            .documento-resolucion .datos-principales { grid-template-columns: repeat(3, 1fr) !important; }
            .documento-resolucion .firmas { grid-template-columns: 1fr 1fr !important; }
@else
            /* 900px de diseño (márgenes incluidos) -> ancho A4 (794px): cada hoja de diseño entra en una hoja real. */
            .documento-resolucion { zoom: .88; max-width: 900px !important; margin: 0 auto !important; padding-top: 28px !important; padding-bottom: 28px !important; }
            /* Título más chico (el h1 por defecto mide 32px): deja lugar para que las firmas entren en la misma hoja. */
            .documento-resolucion .numero-resolucion { margin: 1em 0 !important; }
            .documento-resolucion .numero-resolucion h1 { font-size: 22px !important; margin: 0 !important; }
            /* Rectificación: sus .pagina simulan hojas en pantalla; al imprimir, sin marco y la última sin salto. */
            .documento-resolucion .pagina { border: 0 !important; border-radius: 0 !important; box-shadow: none !important; margin: 0 !important; }
            .documento-resolucion .pagina:last-child { page-break-after: auto !important; }
            .documento-resolucion .indicador-pagina { display: none !important; }
@endif
        }
    </style>
</head>
<body>
    <div class="acciones">
        <a href="{{ route('resoluciones') }}">Volver a resoluciones</a>
        <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    @isset($version)
        <div class="pase">
            <div class="pase-caja">
                <div class="pase-texto">
                    <div class="pase-titulo">Versión anterior n.º {{ $version->version }}: no es la vigente</div>
                    <div class="pase-detalle">
                        Reemplazada el {{ $version->created_at?->format('d/m/Y H:i') }} por {{ $version->user?->name ?? '—' }}
                        @if ($version->rechazo?->observacion_recepcion) · Motivo del rechazo: {{ $version->rechazo->observacion_recepcion }} @endif
                    </div>
                </div>
            </div>
        </div>
    @endisset

    @if ($pase || session('pase_ok') || session('pase_error'))
        <div class="pase">
            @if ($pase)
                @php $entrante = $pase->estado === \App\Models\ResolucionPase::ENVIADO; @endphp
                <div class="pase-caja">
                    <div class="pase-icono" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                            @if ($entrante)
                                <path d="M22 12h-6l-2 3h-4l-2-3H2" /><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
                            @else
                                <path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
                            @endif
                        </svg>
                    </div>
                    <div class="pase-texto">
                        <div class="pase-titulo">{{ $entrante ? 'Entrante: falta recibirla' : 'Pendiente en tu oficina' }}</div>
                        <div class="pase-detalle">
                            De {{ $pase->oficinaOrigen?->nombre ?? '—' }} · {{ $pase->motivoTexto() }}
                            · {{ $entrante ? 'enviada' : 'recibida' }} el {{ ($entrante ? $pase->fecha_envio : $pase->fecha_recepcion)?->format('d/m/Y H:i') }}
                        </div>
                    </div>
                    <div class="pase-botones">
                        @if ($pase->motivo === \App\Models\ResolucionPase::NUMERAR)
                            {{-- Espera número: se lo asigna la numeradora desde su bandeja (no se marca resuelta sin número). --}}
                            @if ($entrante)
                                <form method="POST" action="{{ route('resoluciones.pase', [$resolucion, 'recibir']) }}">@csrf<button type="submit">Recibir</button></form>
                                <button type="button" class="peligro" onclick="const f = document.getElementById('form-rechazar'); f.hidden = !f.hidden; if (!f.hidden) f.querySelector('input[name=motivo]').focus();">Rechazar</button>
                            @endif
                        @elseif ($entrante)
                            <form method="POST" action="{{ route('resoluciones.pase', [$resolucion, 'recibir']) }}">@csrf<button type="submit">Recibir</button></form>
                            <form method="POST" action="{{ route('resoluciones.pase', [$resolucion, 'recibir-resolver']) }}">@csrf<button type="submit" class="principal">Recibir y marcar resuelta</button></form>
                            <button type="button" class="peligro" onclick="const f = document.getElementById('form-rechazar'); f.hidden = !f.hidden; if (!f.hidden) f.querySelector('input[name=motivo]').focus();">Rechazar</button>
                        @else
                            <form method="POST" action="{{ route('resoluciones.pase', [$resolucion, 'resolver']) }}">@csrf<button type="submit" class="principal">Marcar resuelta</button></form>
                        @endif
                    </div>
                    @if ($entrante)
                        <form id="form-rechazar" class="pase-rechazo" method="POST" action="{{ route('resoluciones.pase', [$resolucion, 'rechazar']) }}" hidden>
                            @csrf
                            <input type="text" name="motivo" required minlength="5" maxlength="1000" placeholder="Motivo del rechazo (al menos 5 letras)…">
                            <button type="submit">Confirmar rechazo</button>
                        </form>
                    @endif
                </div>
            @endif
            @if (session('pase_ok'))<div class="pase-aviso ok" role="status">{{ session('pase_ok') }}</div>@endif
            @if (session('pase_error'))<div class="pase-aviso error" role="alert">{{ session('pase_error') }}</div>@endif
        </div>
    @endif

    @if ($conPrototipo)
        <div class="hoja-imprimir">{!! $html !!}</div>
    @else
        <div class="libre">{!! $html !!}</div>
    @endif
</body>
</html>
