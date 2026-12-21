<div class="space-y-4">
    @unless ($desdeOficinas)
        <x-expedientes-tabs activo="ipv" />
    @endunless
    <div class="sirex-skeleton h-11 rounded-xl"></div>
    <x-skeleton.tabla :filas="10" :columnas="5" />
</div>
