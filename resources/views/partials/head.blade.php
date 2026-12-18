<!-- path: resources/views/partials/head.blade.php -->
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}" />

@php
    $titulo = filled($title ?? null) ? $title : match (true) {
        request()->routeIs('dashboard') => 'Panel de Control',
        request()->routeIs('expedientes*') => 'Gestión de Expedientes',
        request()->routeIs('resoluciones*') => 'Gestión de Resoluciones',
        request()->routeIs('listausuarios*') => 'Gestión de Usuarios',
        request()->routeIs('oficinas*') => 'Lista de Oficinas',
        default => null,
    };
@endphp
<title>{{ $titulo ? $titulo.' · SiRex' : 'SiRex · Instituto Provincial de la Vivienda' }}</title>

<link rel="preconnect" href="https://fonts.bunny.net" />
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700,800" rel="stylesheet" />
{{-- Aplica el tema antes de pintar para evitar el parpadeo claro/oscuro (ver window.aplicarTema en app.js). --}}
<script>
    (function () {
        var tema = null;
        try { tema = localStorage.getItem('theme'); } catch (e) {}
        var oscuro = tema === 'dark' || (!tema && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', oscuro);
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])