@php
    // "Volver a cargar" vuelve a la pantalla anterior solo si es de SiRex: el Referer lo manda el navegador y un
    // formulario de otro sitio podría usarlo para mandar a la persona afuera.
    $anterior = url()->previous();
    $volver = parse_url($anterior, PHP_URL_HOST) === request()->getHost() ? $anterior : null;
@endphp
<x-pagina-error titulo="Tu sesión venció" tono="azul"
    texto="Pasó mucho tiempo sin actividad y, por seguridad, la página dejó de ser válida. Volvé a cargarla; si te pide, iniciá sesión de nuevo. Lo que no llegaste a guardar hay que cargarlo otra vez."
    accion="Volver a cargar" :accion-url="$volver"
    icono='<circle cx="12" cy="13" r="8" /><path d="M12 9v4l2.5 1.5M9 2h6" />' />
