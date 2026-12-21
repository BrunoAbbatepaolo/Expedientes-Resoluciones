# Plan: mejoras de UX sugeridas en la revisión de Gemini

Origen: sección "🟡 Mejoras de UX" de la revisión de Gemini (17 puntos). Cada punto se verificó contra el código
el 2026-12-18; las rutas y líneas son aproximadas (buscá con grep si no coinciden).
Las funciones nuevas de la sección "🟢 Funcionalidades que faltan" NO están en este plan.

## 0. Reglas

Las mismas de la sección 0 de `docs/plan-correcciones-pendientes.md` (WSL, TDD, un commit por tarea, sin push,
sin referencias a IAs, nunca .env, nunca escribir en mitiv, ❓ = preguntar, `git add` solo de los archivos de la tarea).
Además, por ser cambios visuales:

- Usá las clases y componentes que ya existen (`sirex-*`, `x-vacio`, `confirmar()`, `toast`). No inventes estilos nuevos
  si hay uno equivalente. Textos en español rioplatense ("tocá", "elegí"), cortos.
- Tailwind v4: si agregás clases nuevas, corré `npm run build` y avisalo en el resumen.
- Probá cada pantalla tocada en 1366×768, en celular (≈390 px) y en modo oscuro.
- Test de Livewire/feature para la lógica (lo que se muestra, el aviso, el filtro). Lo puramente visual (anchos,
  colores) no necesita test, pero sí la verificación a ojo del punto anterior.
- No cambies el formato de la planilla de pases tipo mitiv salvo lo pedido en U15 (y como opción, no por defecto).

## Fuera de este plan (decisión del usuario)

- Renombrar "Mi oficina" / unificar con Expedientes IPV / botón "Registrar ingreso": se resuelve en la migración de
  expedientes (`docs/plan-migracion-expedientes.md`).
- Guardado automático de borradores en base de datos y firma con PIN: son funciones nuevas.

---

## Tanda A — rápidas y de bajo riesgo

**U1. Columnas Asunto y Fojas visibles en monitores comunes.**
`resources/views/livewire/Expedientes/expedientes.blade.php:120,123,138,147` usan `hidden … 2xl:table-cell`
(recién a ≥1536 px). Mostralas desde `lg:` (Asunto con `truncate` y `title` con el texto completo; Fojas angosta).
Revisá que a 1366 px la tabla no genere scroll horizontal; si lo genera, ocultá primero otra columna menos útil.
En `dashboard-panel.blade.php:58,82` la columna Estado hace `xl:hidden 2xl:table-cell`: dejala visible desde `lg:`
si entra.

**U2. El menú ⋮ de Mi oficina se corta en las últimas filas.**
`expedientes.blade.php:182` es `absolute` dentro de un contenedor `overflow-x-auto` (línea 69). En la lista de
resoluciones ya se resolvió lo mismo: mirá ese arreglo (`git log --oneline --grep "ya no se corta"`) y aplicá la misma
técnica. Test no requerido; verificalo abriendo el menú de la última fila.

**U3. Aviso al no encontrar el expediente que se quiere cargar.**
`app/Livewire/Expedientes.php` `buscar()`, rama `else` (≈línea 351): hoy limpia el formulario sin decir nada.
Mostrá un error junto al campo: "No encontramos el expediente X. Revisá el número (formato 1234/425-2026)."
Si el texto tiene guiones en vez de barra (`1234-425-2026`), normalizalo igual que en T17
(`app/Services/ExpedientesIpv.php`) antes de buscar. Test: número inexistente muestra el aviso.

**U4. Ingresos a oficina abre con la oficina activa del usuario.**
`app/Livewire/IngresosOficina.php` `mount()` (≈línea 31) no preselecciona oficina. Hacé lo mismo que
`PasesEmitidos::mount()` (oficina activa → su `mitiv_oficina_id`). Solo si no viene una oficina en la URL. Test.

**U5. Títulos de pestaña correctos.**
`resources/views/partials/head.blade.php:6-20` arma el `<title>` con `routeIs()` e ignora el `#[Title]` de los
componentes (RRHH, Administración salen como "Instituto Provincial de la Vivienda"). Usá el título que el componente
pasa al layout (`$title`) cuando exista, con formato "<título> · SiRex"; dejá el `routeIs` solo como respaldo.
Test: una pantalla de RRHH devuelve su título en el `<title>`.

**U6. Fuente local (sin depender de internet).**
`head.blade.php:22-23` carga Instrument Sans desde `fonts.bunny.net`; una PC sin salida a internet la pierde.
Servila desde el propio sistema (paquete `@fontsource/instrument-sans` importado en `resources/css/app.css`, pesos
400–800) y quitá los `<link>` a bunny. Requiere `npm run build`. Verificá en el navegador (pestaña Red) que no se pida
nada a dominios externos.

**U7. El buscador global (Ctrl+K) lleva directo a la resolución.**
`app/Livewire/BusquedaGlobal.php:59-68`: la resolución abre `route('resoluciones')` sin filtro y solo busca las de la
propia oficina. (a) Abrí la lista ya filtrada por ese número (revisá qué parámetro de URL acepta
`app/Livewire/Resoluciones.php`; si no acepta ninguno, agregá `#[Url]` al buscador). (b) Incluí las resoluciones
recibidas por pase usando el scope `visiblesPara` del modelo en lugar del `where oficina_id` manual. Tests de ambos.

## Tanda B — resoluciones

**U8. "Usar el siguiente disponible" al numerar desde la lista.**
En `/resoluciones`, el modal "Modificar datos" de una resolución sin número no sugiere número (en la bandeja sí:
ver `Bandeja::abrirNumerar`). Si el usuario puede numerar (`Numeracion::puedeNumerar`), mostrá un chip de un clic
"Usar el siguiente disponible (N)" con `Numeracion::siguiente()`. Al guardar se sigue validando con
`Numeracion::reservar` (no lo saltees). Test: el chip aparece solo para quien numera y completa el campo.

**U9. Rechazar con motivo desde la hoja de la resolución.**
`resources/views/resoluciones/imprimir.blade.php`: la barra tiene "Recibir" y "Recibir y finalizar" pero no
"Rechazar". Agregá "Rechazar" con un campo de motivo obligatorio, usando el mismo método de rechazo que la bandeja
(`CircuitoPases`), mismas reglas de permiso. No lo muestres en pases "Para asignar número" si la bandeja tampoco lo
permite ahí (revisalo). Test: rechazar desde la hoja deja el pase rechazado con el motivo.

**U10. Aviso si el expediente ya tiene resoluciones.**
En `CrearResolucion`, al completar el número de expediente, si ya hay resoluciones cargadas para ese expediente
(visibles para el usuario), mostrá un aviso no bloqueante: "Este expediente ya tiene la resolución N (tipo) —
Ver PDF". ❓ ¿Avisar por cualquier resolución del expediente o solo si es del mismo tipo? (Recomendación: avisar por
cualquiera y destacar si es del mismo tipo.) Test.

**U11. No perder lo escrito.**
Ya existe aviso al cerrar la pestaña (`crear-resolucion.blade.php:170`, `beforeunload`) y confirmación al "Volver"
(línea 141). Falta: (a) avisar también al salir por un link del menú (navegación de Livewire `wire:navigate`, que
no dispara `beforeunload`); (b) verificar si pasar de "Completar los datos" a "Cambiar el texto" con datos ya cargados
pisa algo; si pisa, pedir confirmación con `confirmar()`. Test de (b) si corresponde; (a) verificar a mano.

**U12. "Otra resolución" va directo a la hoja editable.**
`elegir-resolucion.blade.php:55` abre `resoluciones.crear` con tipo `Otros`, que no tiene plantilla. Verificá qué pasa
hoy si se elige "Completar los datos": si falla o no tiene sentido, para `Otros` saltá la elección de modo y abrí
directo "Cambiar el texto" con encabezado institucional y un selector de fecha visible. Test.

## Tanda C — legibilidad, expedientes y RRHH

**U13. Modo de mayor legibilidad.**
Requisito de `PRODUCT.md:76`, no existe. En ajustes → Apariencia, interruptor "Letra más grande y más contraste":
agrega una clase en `<html>` que sube la letra base de 16 a 18 px y aumenta la opacidad de textos secundarios y
paneles de vidrio (los `/50`–`/60` pasan a ≈`/80`). Guardalo igual que el modo oscuro (revisá cómo se guarda hoy y
usá el mismo mecanismo; sin columnas nuevas si no hace falta). Probá las pantallas principales: panel, Mi oficina,
Expedientes IPV, resoluciones, bandeja, RRHH. Requiere `npm run build`.

**U14. Selector de oficinas con buscador.**
Los desplegables de oficinas del IPV (Ingresos a oficina, Pases emitidos, Expedientes IPV) tienen cientos de
opciones. Hacé un componente Blade/Alpine reutilizable (combobox que filtra al tipear, accesible con teclado) y
usalo en esas tres pantallas. Sin librerías nuevas. Test de que el valor elegido llega al componente Livewire.

**U15. Planilla de pases: una hoja por oficina destino (opcional).**
`resources/views/expedientes/imprimir-pases.blade.php` imprime todos los destinos seguidos. Agregá la opción
"Una hoja por oficina destino" (salto de página por destino, con su encabezado y firmas) en el modal de imprimir
pases de Expedientes IPV y en Pases emitidos. Por defecto, apagada (queda el formato mitiv de siempre). Test.

**U16. Feriados: abrir en el mes actual.**
El calendario de feriados abre en enero. Ubicá la pantalla (`grep -rn -i feriado app/Livewire resources/views`),
hacé que muestre primero el mes actual y resalte el próximo feriado. Test del mes inicial.

**U17. Mi RRHH: cuánto falta para que una tardanza compute falta.**
Mostrá al empleado un indicador "Llevás N de M llegadas tarde este mes (a la M.ª computa una falta)". Tomá M y el
conteo de la misma regla que usa `app/Services/Rrhh/CalculoAsistencia.php` (no dupliques números fijos). Si la regla
no existe así en el código, ❓ preguntá antes de inventarla. Test.

**U18. Reporte de presentismo de todo el instituto.**
`app/Http/Controllers/Rrhh/ReporteController.php:100` exige elegir oficina. ❓ Antes de hacerlo, confirmá con el
usuario: ¿"Todas las oficinas" en un solo CSV/impresión, solo para RRHH? Cuidar el tiempo de respuesta (medilo contra
mitiv en solo lectura con un mes completo); si tarda más de ≈30 s, proponé generarlo en segundo plano.

---

## Al terminar cada tanda
1. Suite completa verde, Pint y PHPStan OK, `npm run build` si hubo clases o CSS nuevos.
2. Resumen: tareas y commits, resultado de la suite, preguntas ❓, si hace falta `migrate` o `npm run build`, y
   capturas o descripción de cómo se ve cada cambio visual en 1366×768 y en celular.
3. Esperar el OK antes de la tanda siguiente.
