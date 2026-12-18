{{-- Página de error del servidor: sin layout, sin Vite, sin base de datos ni usuario (tiene que verse aunque falle
     todo lo demás). Nunca muestra detalles técnicos. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $titulo }} · SiRex</title>
    <style>
        :root { color-scheme: light dark; --tinta: #1f2937; --suave: rgba(31, 41, 55, .68); --fondo: #fff; --azul: #00519e; --acento: {{ $acento ?? '#cf2972' }}; }
        @media (prefers-color-scheme: dark) { :root { --tinta: #e5e9ee; --suave: rgba(229, 233, 238, .7); --fondo: #0f1720; --azul: #8fc1ee; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--fondo);
            background-image: radial-gradient(circle at 12% 15%, rgba(0, 81, 158, .14), transparent 55%);
            color: var(--tinta); font: 15px/1.5 'Instrument Sans', ui-sans-serif, system-ui, 'Segoe UI', sans-serif; }
        main { max-width: 26rem; text-align: center; }
        .icono { width: 88px; height: 88px; margin: 0 auto 24px; border-radius: 999px; display: grid; place-items: center;
            color: var(--acento); background: color-mix(in srgb, var(--acento) 12%, transparent); }
        .icono svg { width: 44px; height: 44px; }
        h1 { margin: 0 0 8px; font-size: 1.5rem; font-weight: 600; }
        p { margin: 0 0 24px; color: var(--suave); }
        a { display: inline-block; padding: 10px 20px; border-radius: 10px; background: #00519e; color: #fff; font-weight: 600; text-decoration: none; }
        a:hover { background: #003d7a; }
        a:focus-visible { outline: 2px solid var(--azul); outline-offset: 3px; }
        .marca { margin-top: 32px; font-size: .8rem; color: var(--suave); }
    </style>
</head>
<body>
    <main>
        <div class="icono" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $icono !!}</svg>
        </div>
        <h1>{{ $titulo }}</h1>
        <p>{{ $texto }}</p>
        <a href="/">Volver al inicio</a>
        <div class="marca">SiRex · Instituto Provincial de Vivienda y Desarrollo Urbano de Tucumán</div>
    </main>
</body>
</html>
