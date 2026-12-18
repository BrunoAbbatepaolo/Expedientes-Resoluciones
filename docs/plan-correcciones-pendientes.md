# Plan de acción: correcciones pendientes de la revisión (SiRex)

Fecha: 2026-12-18 · Rama: `feature/multi-oficina` · Estado de partida: suite completa verde (527 tests).

Este plan lo ejecuta otra IA. Es autocontenido: cada tarea dice el problema, dónde está, qué hacer y cómo se
comprueba. Lo ya resuelto está en `docs/plan-decisiones-revision-gemini.md` (no rehacerlo).

---

## 0. Reglas de trabajo (obligatorias)

**Stack:** Laravel 13, Livewire 4 / Volt, Alpine, Tailwind v4, Pest, Pint, Larastan. Textos de la interfaz y
comentarios en **español rioplatense** (vos), como el resto del código.

**Comandos** (PHP corre solo en WSL; desde Windows/Git Bash):

```bash
# un archivo de tests
MSYS_NO_PATHCONV=1 wsl -d Ubuntu -- bash -c 'cd /mnt/c/Users/Bruno/Documents/Claude/Expedientes-Resoluciones && vendor/bin/pest tests/Feature/XxxTest.php'
# suite completa (al terminar cada tanda)
MSYS_NO_PATHCONV=1 wsl -d Ubuntu -- bash -c 'cd /mnt/c/Users/Bruno/Documents/Claude/Expedientes-Resoluciones && vendor/bin/pest --parallel'
# formato y análisis estático de lo que tocaste
MSYS_NO_PATHCONV=1 wsl -d Ubuntu -- bash -c 'cd /mnt/c/Users/Bruno/Documents/Claude/Expedientes-Resoluciones && vendor/bin/pint --dirty && vendor/bin/phpstan analyse --memory-limit=1G <archivos>'
# si agregás clases de Tailwind nuevas
npm run build
```

**Reglas:**
1. Cada tarea: test que falla → arreglo → test verde → Pint → PHPStan sin errores en los archivos tocados.
2. Un commit por tarea, conventional commits en español (`fix: ...`, `feat: ...`). `commit` y `push` como
   comandos **separados**. **No hagas push** sin que el usuario lo pida. Nunca `push --force`.
3. En los mensajes de commit no pongas referencias a IAs (ni "Co-Authored-By", ni nombres de asistentes).
4. **No leas ni muestres `.env`** ni credenciales. **Nunca escribas en la base de mitiv** (`pgsql_mitiv`,
   192.168.1.95): es solo lectura.
5. Cambios mínimos: no refactorices ni agregues funciones fuera de la tarea. Si una tarea exige una decisión que el
   plan no resuelve, **pará y preguntá** (están marcadas con ❓).
6. Ojo Blade: no mezcles `@php(...)` en línea con un bloque `@php ... @endphp` en el mismo archivo (rompe la
   compilación con "unexpected end of file").
7. Componentes `#[Lazy]` (p. ej. `ConsultaIpv`) se testean con `Livewire::withoutLazyLoading()`.
8. No incluyas en commits `.claude/` ni `.impeccable/`.

---

## Tanda 1 — Seguridad y datos (hacer primero)

### T1. Calendario de tareas del Panel sin permisos ni oficina
- **Dónde:** `resources/views/livewire/dashboard-calendar.blade.php:37` (`public $hasPermission = true;` marcado
  TEMPORAL); consultas `Task::` en líneas ~91, 134, 143, 163, 175, 201, 213. Modelo `app/Models/Task.php` (no tiene
  `oficina_id`).
- **Problema:** cualquier usuario ve, edita y borra las tareas de todo el IPV.
- **Hacer:**
  - Migración: `tasks.oficina_id` (nullable, índice) y `tasks.user_id` si no existe (quién la creó).
  - Al crear: `oficina_id = auth()->user()->oficinaAsignadaId()`, `user_id = auth()->id()`.
  - Todas las consultas (listar, ver, editar, borrar) filtran por la oficina activa del usuario; editar/borrar una
    de otra oficina → 403 (usar `findOrFail` dentro del scope de la oficina).
  - Reemplazar `$hasPermission = true` por un cálculo real: tener oficina asignada. Sin oficina, el calendario
    se muestra vacío con un aviso, sin botones.
  - Las tareas viejas sin oficina: no las ve nadie salvo que ❓ el usuario indique a qué oficina asignarlas
    (dejarlas con `oficina_id` null y no mostrarlas).
- **Test:** usuario de oficina A no ve ni puede editar/borrar tareas de B; crear guarda oficina y usuario.

### T2. "Eliminar cuenta" borra el usuario de verdad
- **Dónde:** `resources/views/livewire/settings/profile.blade.php` incluye `delete-user-form`
  (`resources/views/livewire/settings/delete-user-form.blade.php`), que hace `->delete()`; `User` no usa SoftDeletes.
- **Hacer:** quitar el formulario de borrar cuenta de la pantalla de perfil (y su ruta/acción si quedan
  accesibles). Las bajas de usuarios las hace un administrador (no hay campo `activo` todavía: no lo agregues en
  esta tarea).
- **Test:** el perfil no muestra "Eliminar cuenta"; llamar a la acción de borrado no borra al usuario (403/404).

### T3. Montos: `formatearMoneda` borra la coma decimal
- **Dónde:** `app/Helpers/fecha.php:34-43`. Hoy hace `str_replace(['$', ','], '', $monto)`: `12500,50` →
  `1.250.050,00`.
- **Hacer:** interpretar formato argentino: quitar `$` y espacios; si tiene coma, los puntos son miles (quitarlos)
  y la coma es decimal (cambiarla por punto); si no tiene coma y tiene un solo punto con 1–2 decimales, es decimal;
  si tiene puntos de miles sin coma (`12.500`), son miles. Salida `number_format(..., 2, ',', '.')`. Vacío → `''`;
  texto no numérico → se devuelve tal cual.
- **Test (unit, dataset):** `12500,50`→`12.500,50`; `12.500,50`→`12.500,50`; `$ 12.500`→`12.500,00`;
  `12500.5`→`12.500,50`; `12500`→`12.500,00`; `''`→`''`; `abc`→`abc`.
- Revisar con grep dónde se usa (`formatearMoneda(`) y que ningún test existente se rompa.

### T4. Imprimir la planilla de pases no debe exigir "exportar listados"
- **Dónde:** `app/Models/User.php:77-81` `puedeVerListados()` = `expediente_ver` **y** `exportar_listados`;
  usado en `app/Http/Controllers/InformesExpedientesController.php` (`exigirPermiso`, para `pasesImprimir` y
  `pasesCsv`), `app/Livewire/ConsultaIpv.php:107` (`puedeImprimirPases`), `app/Livewire/PasesEmitidos.php`,
  `app/Livewire/IngresosOficina.php:33`, `app/Http/Controllers/IngresosOficinaCsvController.php:16`.
- **Hacer:** nuevo `User::puedeImprimirPases()` = solo `expediente_ver`. Usarlo en `pasesImprimir`, en la pantalla
  `PasesEmitidos` (ver e imprimir) y en el botón "Imprimir pases" de `ConsultaIpv`. El **CSV** sigue con
  `puedeVerListados()` (exportar). Ajustar el comentario del controlador.
- **Test:** usuario con `expediente_ver` sin `exportar_listados`: imprime (200) pero el CSV da 403.

### T5. Plantillas legales con errores de texto
Archivos en `resources/views/prototipos/`. Son documentos legales: **cambiar solo lo indicado**.
- `Transferencias.blade.php:154`: "se encuentra **adjuvant** el Boleto" → "se encuentra **adjunto** el Boleto".
- `Transferencias.blade.php:188-193`: "a favor de los Señores" fijo y "cónyuges en primeras nupcias" condicionado
  a `nombre_titular_nuevo` (siempre presente). Cambiar:
  - línea 188: `a favor de los Señores` → `a favor de <x-resolucion.segun si="nombre_cotitular_nuevo" con="los Señores" sin="el/la Señor/a" />`
    (mirar cómo está hecho `<x-resolucion.segun>` en la línea 187 y respetar su sintaxis).
  - línea 193: `si="nombre_titular_nuevo"` → `si="nombre_cotitular_nuevo"`.
  - ❓ línea 157 dice "la Señora" fijo para el titular nuevo: preguntar al usuario antes de tocarla.
- `Rectificacion.blade.php:273`: "instrumento legal **respective**" → "instrumento legal **respectivo**".
- `Rectificacion.blade.php:298` y `:349`: "**según es siguiente detalle**" → "**según el siguiente detalle**".
- `Rectificacion.blade.php:364`: quita el `/2012` fijo después de `num_res_adjudicacion` y cambiá el placeholder de
  ese campo a `[NÚMERO/AÑO]` para que se cargue el número completo.
- `Resciciones.blade.php:180`: "facultando al Instituto de Vivienda **de la cláusula Décimo Primera,** dar por
  finalizado" → "facultando al Instituto de Vivienda **a** dar por finalizado".
- **Test:** por cada plantilla, renderizar el documento (ver cómo lo hacen los tests existentes de
  `Documento::html`) y comprobar el texto nuevo y que el viejo no aparece; Transferencias con y sin cotitular
  nuevo ("los Señores … cónyuges" solo con cotitular).
- Al terminar, listar al usuario cada frase antes/después en el resumen.

---

## Tanda 2 — Resoluciones

### T6. "Modificar datos" en resoluciones de plantilla
- **Dónde:** `app/Livewire/Forms/ResolucionForm.php` (bloque "Las de Plantilla completa…", ~líneas 95-106):
  `array_filter(..., fn ($v) => $v !== null)` descarta los vacíos, así que borrar el número deja el viejo en
  `datos.campos.num_res` y en el PDF.
- **Hacer:** para `num_exp`, `num_res`, `fecha_res`, copiar el valor aunque sea null (borrar = borrar en el PDF).
  Además mapear `cod_barrio`→`manzana` y `cod_casa`→`lote` en `datos.campos` (son los nombres que usa la plantilla).
- **Test:** quitar el número desde "Modificar datos" lo quita del documento regenerado; cambiar manzana/lote se
  ve en el documento.

### T7. Barrio vacío en 7 de 13 tipos
- **Dónde:** `app/Livewire/CrearResolucion.php` (`persistirResolucion(... barrio: $this->datos['nombre_barrio'] ...)`
  en `guardarPlantilla` y `guardarPersonalizado`). Solo `conjunto` usa `nombre_barrio`; 7 plantillas usan
  `nombre_plan` / `nombre_emprendimiento`.
- **Hacer:** barrio = primer no vacío de `nombre_barrio`, `nombre_plan`, `nombre_emprendimiento`.
- **Test:** guardar una de un tipo con `nombre_plan` deja `barrio` cargado.

### T8. Adjuntos: solo se abre el primero / vista previa vieja
- **Dónde:** `resources/views/livewire/resoluciones.blade.php` (~línea 200) enlaza solo `$adjuntos->first()`.
  Sesión `archivos_pdf_resolucion` no se limpia en `mount` de `CrearResolucion`; `ResolucionArchivoController` la
  lee por índice.
- **Hacer:** listar todos los adjuntos (un enlace por archivo, con su nombre). En `CrearResolucion::mount` limpiar
  `session()->forget('archivos_pdf_resolucion')` salvo que se esté corrigiendo una existente que los necesite
  (verificar el flujo antes).
- **Test:** con 2 adjuntos se ven 2 enlaces; abrir la pantalla de crear con una sesión vieja no muestra ese PDF.

### T9. Ficha IPV: resoluciones recibidas por pase no abren
- **Dónde:** vista de ficha IPV (buscar `$accesible` en `resources/views/livewire/` con grep); ignora
  `Resolucion::recibidaPor($oficinaId)`.
- **Hacer:** `$accesible` también es true si `recibidaPor` la oficina del usuario.
- **Test:** la oficina destino de un pase ve el enlace al PDF en la ficha IPV.

---

## Tanda 3 — Panel, perfil, auditoría

### T10. Foto de perfil en el menú y borrado de la anterior
- **Dónde:** se guarda con `store('profile-photos', 'public')`
  (`resources/views/livewire/settings/profile.blade.php:89`) pero se busca/borra con `Storage::exists('public/'...)`
  en el disco por defecto (líneas 84, 112) y con `Storage::exists(...)` en
  `resources/views/components/layouts/app/sidebar.blade.php:320` y `components/settings/layout.blade.php:20`.
- **Hacer:** usar `Storage::disk('public')` en todos lados, sin prefijo `public/`.
- **Test:** con `Storage::fake('public')`: subir foto, subir otra → la vieja se borra; el menú muestra la foto.

### T11. Panel: "Resoluciones del mes" de todo el IPV
- **Dónde:** `app/Livewire/DashboardPanel.php:66` (`Resolucion::whereBetween('fecha', …)` sin oficina), bajo el
  título "Registro de mi oficina en SiRex".
- **Hacer:** filtrar por la oficina activa del usuario (`oficinaAsignadaId()`), como el resto del bloque.
- **Test:** una resolución de otra oficina no suma.

### T12. Auditoría en la misma conexión y solo campos cambiados
- **Dónde:** `app/Traits/Auditable.php` (evento `updating`, compara `getOriginal` vs `getDirty`) y modelo de
  auditoría (conexión por defecto). `Expediente`, `Pase`, `RrhhPedidoLicencia`, `RrhhJustificacion`, etc. están en
  `mysql_admin`.
- **Hacer:** grabar la auditoría en la conexión del modelo auditado (o registrarla con `DB::afterCommit` para que
  no quede si se revierte). Guardar solo los campos que cambiaron (antes/después).
- **Test:** una transacción que falla no deja auditoría; una edición registra solo los campos cambiados.
- ❓ Si cambiar la conexión exige migrar la tabla de auditoría a `mysql_admin`, preguntar antes.

### T13. Organigrama sin auditoría
- **Dónde:** modelos `RrhhJefatura` y `RrhhOficinaPadre`.
- **Hacer:** agregarles `use Auditable;`.
- **Test:** asignar/quitar un jefe deja registro.

---

## Tanda 4 — RRHH y Expedientes

### T14. Licencias: confirmarse el propio pedido
- **Dónde:** `PedidosLicencia::confirmar` (sin control de "propio"); un pedido sin jefe pasa directo a
  `AprobadoJefe` (~línea 134).
- **Hacer:** prohibir confirmar/aprobar un pedido propio (`$alcance->empleadoId === $pedido->empleado_id` →
  error de validación "No podés confirmar tu propio pedido").
- **Test:** el confirmador con pedido propio sin jefe no lo puede confirmar.

### T15. "Sincronizar ahora" con el agente apagado
- **Dónde:** acción `sincronizarAhora` (grep en `app/`): no mira `config('sirex.relojes_activo')`.
- **Hacer:** si está apagado, no conectar y avisar "La lectura de relojes está desactivada".
- **Test:** con `sirex.relojes_activo=false` no se llama al cliente de relojes.

### T16. Horarios especiales
- **Dónde:** `app/Services/Rrhh/HorariosEspeciales.php`.
- **Hacer:** (a) permitir horario solo de tarde: mañana opcional, pero al menos un tramo completo (desde y hasta).
  (b) `finalizar()`: si `vigente_hasta` ya pasó, no cambiarlo (hoy lo extiende hasta ayer).
- **Test:** cargar solo tarde funciona; finalizar uno vencido no cambia su fecha.

### T17. Búsqueda en Expedientes IPV
- **Dónde:** `app/Services/ExpedientesIpv.php`, regex `/^\d+(\/[\d\-]*)?$/` de la búsqueda.
- **Hacer:** (a) solo dígitos (p. ej. DNI) busca por número de expediente **y** por documento del causante;
  (b) aceptar el número con guiones `7780-440-2026` como `7780/440-2026`.
- **Test:** ambos casos encuentran el expediente (usar los fakes de `tests/Support/MitivFalso.php`).

### T18. "Mi oficina": filtro por fecha de ingreso
- **Dónde:** pantalla "Mi oficina" de expedientes (`app/Livewire/Expedientes/` o `Expedientes.php`): filtra por
  `created_at`; `resetPage` solo al buscar.
- **Hacer:** filtrar por la fecha de ingreso del expediente; `resetPage()` también al cambiar las fechas/filtros.
- **Test:** un expediente cargado hoy con ingreso de ayer aparece filtrando ayer.

---

## Fuera de este plan (no hacer)
- Migración de pases de mitiv (`docs/plan-migracion-expedientes.md`): bloqueada hasta tener usuario de escritura.
- "Mi oficina" rechaza expedientes cargados por otra oficina: se rehace con esa migración.
- Mejoras de diseño/UX y funciones nuevas sugeridas (fuentes externas, columnas `2xl:`, usuario "activo",
  reporte RRHH sin oficina): esperar decisión del usuario.

## Al terminar cada tanda
1. Suite completa verde, Pint y PHPStan OK.
2. Resumen al usuario: tareas hechas, commits, preguntas ❓ pendientes, y si hace falta `php artisan migrate` o
   `npm run build`.
