<div class="space-y-4">
    <div>
        <x-rrhh.encabezado titulo="Tablas" />
        <x-personal.fecha-datos />
    </div>

    <x-personal.pestanias :opciones="$tablas" :activa="$tabla" propiedad="tabla" etiqueta="Tabla" />

    <div class="max-w-md"><x-personal.campo etiqueta="Buscar" type="search" wire:model.live.debounce.300ms="texto" placeholder="Código o descripción" /></div>

    <x-personal.tabla :columnas="$datos['columnas']" :filas="$datos['filas']" />
</div>
