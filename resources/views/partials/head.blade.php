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

{{-- Aplica el tema y el modo de legibilidad antes de pintar para evitar parpadeos (ver app.js). --}}
<script>
    (function () {
        var tema = null;
        var legible = false;
        try {
            tema = localStorage.getItem('theme');
            legible = localStorage.getItem('legibilidad') === '1';
        } catch (e) {}
        var oscuro = tema === 'dark' || (!tema && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', oscuro);
        document.documentElement.classList.toggle('sirex-legible', legible);
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])