# HANDOFF — Personal del SCO, etapa 2 (2026-12-29)

Rama `feature/personal-sco`, commits locales, **sin push**. Plan y resultado: `docs/plan-personal-sco-etapa2.md`.

**Hecho:** consulta de solo lectura en `/personal`: Legajos y ficha, Novedades, Tablas y 16 reportes (hoja A4 y CSV), más el enlace desde la ficha de RRHH. 792 tests pasan; Pint y PHPStan limpios. Totales iguales a los de la exportación del SCO.

**Demo:** migrada (`personal_accesos`) y con el código nuevo. Respaldo previo: `~/sirex-demo/backups/antes-etapa2-20261229-142827`. Queda una copia de prueba con datos reales para borrar: `~/sirex-demo/prueba-etapa2`.

**Reglas a mantener:**
- Reportes nuevos: una entrada en `Reportes/Catalogo.php`; las columnas salen de `Reportes/Columnas.php`.
- Abrir una ficha o pedir un reporte (novedades o familiares) por legajo queda en `personal_accesos`. La pantalla Novedades y los listados generales no se registran.

**Próximos pasos:** que Personal compare las pantallas con el SCO; probar las migraciones en MySQL (solo se probaron en SQLite); etapa 3 (carga), no empezada.

**Anotado, sin hacer:** los otros CSV de SiRex usan `fputcsv` sin `escape: ''`: un texto con `\"` puede desarmar la fila.

---

# HANDOFF — Personal del SCO, etapa 1 (2026-12-28)

Rama `feature/personal-sco`, commits locales, **sin push**. Spec: `docs/spec-personal-sco.md`. Plan: `docs/plan-personal-sco-etapa1.md`.

**Hecho (tareas 1 a 7):** modo `SIREX_PERSONAL_MODO` y permisos `personal_*`, comando `personal:importar`, vínculo con mitiv y pantalla `/personal/diferencias`. 732 tests pasan.

**Tarea 8, terminada.** Datos: `Anita/clean_personal`, exportados del `.101` (producción), al 22/12/2026. Reemplazan las cantidades esperadas del plan (eran de septiembre).
- Probado en una copia de las bases de la demo (`~/sirex-demo/prueba-personal`): cantidades iguales a un cálculo independiente, repetir no cambia nada, 12 s y 250 MB. Pantalla revisada en escritorio y celular, claro y oscuro.
- Revisión independiente hecha y sus correcciones aplicadas.

**Demo actualizada el 29/12/2026:** migrada, importada y reiniciada. Respaldo previo en `~/sirex-demo/backups/antes-personal-20261229-112226`. La copia de prueba se borró.

**Vale el SCO (29/12/2026, decisión de Bruno).** Para los vinculados, SiRex muestra del SCO: nombre, CUIL, domicilio, nacimiento, ingreso, servicios públicos reconocidos, activo/pasivo y categorías. Si el SCO no tiene el dato, o con Personal apagado, queda mitiv. En mitiv no se escribe.
- `EmpleadoBuilder` aplica `DatosSco` a todo `Empleado` leído, solo sobre las columnas leídas (no agrega datos que el usuario no puede ver). `soloMitiv()` da los datos crudos (lo usa Diferencias). `activos()` y `pasivos()` siguen el estado del SCO. Las categorías van aparte: `CategoriasSco`.
- **Ingreso y servicios reconocidos van juntos.** Con el ingreso solo, 8 personas perdían vacaciones por error. Juntos, en el período 2025: 5 suben, 2 bajan y el resto queda igual.
- El caso que baja a 0 días ingresó en 2026 según el SCO y tiene años reconocidos: la fórmula no da días si el ingreso es posterior al período. A confirmar con Personal.
- Los servicios privados reconocidos del SCO no se suman (mitiv tampoco los tiene).
- El filtro de categoría usa el número en la URL, ya no el id de mitiv.

**Mejoras menores anotadas, sin hacer:**
- Si mitiv no responde al importar, quien pasó de activo a pasivo queda sin vínculo hasta la próxima importación, y la pantalla no lo avisa.
- Un número ilegible en un campo numérico se lee a medias o queda vacío sin aviso (hoy no hay ningún caso).

---

# HANDOFF — Módulo RRHH (2026-10-07)

## Dónde quedamos
Rama `feature/modulo-rrhh` (sale de `feature/expedientes-ipv`, **sin push**). Spec: `docs/spec-modulo-rrhh.md`. Plan: `docs/plan-modulo-rrhh-fase1.md` (las 12 tareas hechas).

**Fase 1 (consulta) terminada:** Mi RRHH, Mi equipo, Personal + ficha (pestañas por nivel, registro de accesos, archivos), Asistencia (hoy, grilla, fichadas crudas, estado del lector), Licencias (+ adeudadas), Calendario, Organigrama (+ comando `rrhh:cargar-organigrama`), Reportes (imprimible + CSV), búsqueda Ctrl+K de empleados.
Verificado: 219 tests verdes, PHPStan limpio, prueba de humo con datos reales de mitivdb (todas las pantallas 200, ninguna supera ~1 s).

## Antes de usar en producción
1. `php artisan migrate` (tablas `rrhh_oficina_padres`, `rrhh_jefaturas`, `rrhh_accesos`, `rrhh_horarios_especiales`, `rrhh_tipos_pedibles`, `rrhh_pedidos_licencia`).
2. `npm run build` (Tailwind ahora escanea `app/Enums`).
3. `php artisan rrhh:cargar-organigrama --simular` y luego sin `--simular`; completar a mano en Organigrama lo que quede sin superior y asignar jefes.
4. Dar `rrhh_ver` a RRHH y `rrhh_sensibles` + `rrhh_horarios` solo a la jefa de RRHH (Usuarios → permisos).
5. Cargar `legajo` en los usuarios para que vean Mi RRHH.
6. RRHH valida la lista de tipos que "no fichan" (`SIREX_RRHH_TIPOS_SIN_FICHAR`, spec sección 3).
7. Pedir al admin del sistema viejo los índices de la spec (sección 8).

## Próximos pasos
- Fase 1b (hecha, apagada por defecto): pedido de licencias. Para usarla: `SIREX_RRHH_PEDIDOS=true`, dar `rrhh_confirmar_pedidos` (+ `rrhh_ver`) a quien confirma, y habilitar tipos en Licencias → "Tipos que se pueden pedir". Sin tipos, nadie puede pedir. Al confirmar, RRHH carga la licencia a mano en el sistema viejo.
- Fase 2: cargas + importador (spec 7) — plan aparte.
- Fase 3: automatizar el programa lector de relojes (el usuario lo va a pasar).
- Abrir PR draft cuando el usuario lo pida.

## Servidor demo y agente de relojes
Un comando: `wsl -d Ubuntu -- bash /mnt/c/Users/Bruno/Documents/Claude/Expedientes-Resoluciones/scripts/demo-wsl.sh up` (`down|status|sync`). Detalle, variables, lentitud y botón «Sincronizar ahora»: `docs/entorno-demo-wsl.md`.

## Cómo correr tests
PHP solo en WSL. Copia rápida en `~/sirex-bench`: rsync del repo (excluir .env, vendor, storage, node_modules, .git) y `php artisan test` ahí. Entorno demo con datos reales de mitiv en solo lectura: SQLite en `~/sirex-demo` + variables `DB_*`/`ADMIN_DB_*`/`LEGUI_DB_*` a sqlite, `SESSION_DRIVER=file`, `CACHE_STORE=file`. Usuario `demo@sirex.test` / `demo1234` (tiene `rrhh_ver` y es jefe de Cómputos).

## Decisiones clave
- RRHH usa el catálogo `mitivdb.oficinas` (≠ `expediente_oficinas`). Jefes en `rrhh_jefaturas`, dependencia en `rrhh_oficina_padres`.
- Inasistencia registrada en mitivdb manda sobre lo calculado (82 ausente, 7 tarde).
- "Ausencias" de regímenes sin fichar → Justificado, no Licencia.
- Vacaciones: saldo calculado por SiRex, solo período vigente (año anterior). Horarios especiales en SiRex reemplazan al del viejo.
- Hora local: `App\Services\Rrhh\Hora` (zona `SIREX_RRHH_ZONA`, default Tucumán; tests en UTC).

## Agente de relojes (implementado, apagado por defecto — 2026-10-08)
Spec: `docs/spec-agente-relojes.md` (sección 5 = puesta en marcha paso a paso). Análisis: `docs/analisis-lector-relojes.md`.

**Hecho (tests verdes, 272):** cliente PHP de solo lectura del protocolo ZKTeco validado contra los relojes reales `.198` y `.199`; comandos `relojes:probar`, `relojes:agregar`, `relojes:sincronizar`; planificador cada 5 min (solo con `SIREX_RELOJES_ACTIVO=true`); tablas `rrhh_relojes` y `rrhh_fichadas`; doble escritura al sistema viejo con conexión aparte `pgsql_mitiv_escritura` (apagada: `SIREX_RELOJES_ESCRIBIR_MITIV`); estado por reloj y alerta en Asistencia. Probado de punta a punta con los relojes reales en el entorno demo (la doble escritura solo contra una base simulada: nunca se escribió en la base real).

**Pendiente / decisiones del usuario:**
1. Dar de alta los relojes y encender el agente en el servidor de SiRex (necesita el planificador de Laravel corriendo).
2. Para la doble escritura: crear el usuario de PostgreSQL acotado, apagar el lector viejo y recién entonces encenderla (ver spec, sección 5).
3. Rotar las claves que estaban en texto plano en el programa viejo.
4. Reloj facial `.197`: caído; validar el protocolo con él cuando se repare. `.223` está dado de baja en los hechos.
5. Fase 2: que las pantallas lean `rrhh_fichadas` (`fuente=sirex`) y borrado de memoria de los relojes (`BORRAR_REGISTROS`), hoy fuera de alcance.

## Seguridad (2026-10-09)
- Cabeceras en todas las respuestas web: `App\Http\Middleware\CabecerasDeSeguridad` (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP, CSP solo con frame-ancestors/base-uri/form-action/object-src; HSTS solo con HTTPS). Sin `script-src` a propósito: Livewire/Alpine usan inline.
- Tope general de pedidos: RateLimiter `global` (AppServiceProvider), `SIREX_LIMITE_PETICIONES` (300/min por usuario; 1/3 por IP sin sesión). Recuperar clave: 5 por hora por correo+IP.
- Contraseñas: `Password::defaults()` = 8 caracteres, mayúsculas, minúsculas y números (símbolo recomendado, no exigido).
- Auditoría en `audits` (`Audit::registrar`): `permisos` (agregados/quitados), `usuario_creado`, `oficina`, `clave_cambiada`, `clave_inicial_cambiada`. Todavía no hay pantalla para verla.
- `concurrently` pasó a devDependencies; `npm audit fix` aplicado (queda 1 aviso bajo de Quill que no aplica: no se usa su exportación HTML).
- Pendiente en producción: `APP_DEBUG=false`, HTTPS + `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, rotar claves expuestas, usuario PostgreSQL acotado, `storage:link` no debe exponer PDFs viejos. Sin 2FA.

## Próximo paso (acordado, para otro día): pantalla de Auditoría
- Hoy `audits` ya guarda: `permisos`, `usuario_creado`, `oficina`, `clave_cambiada`, `clave_inicial_cambiada` (vía `Audit::registrar`) y, por el trait `Auditable`, created/updated/deleted de Expediente, RrhhHorarioEspecial y RrhhPedidoLicencia. Falta la pantalla para verlos.
- Ideas a validar con Bruno antes de armarla: quién puede verla (¿`lista_usuario_editar` o un permiso nuevo?), filtros (usuario, evento, fechas, texto), detalle legible del antes/después (permisos agregados/quitados con nombres del catálogo), paginación, exportar, y no mostrar nunca claves. Evaluar auditar también inicios de sesión fallidos y cambios de permisos hechos por consola.
- Usar el diseño actual (sirex-glass-card, x-rrhh.estado/chips, x-vacio, filas con `divide-y`) y agregar test de autorización y de consultas (RendimientoTest).

## Panel Admin (2026-10-14)
- `/admin` (`App\Livewire\Admin\PanelAdmin`), permiso nuevo `admin_ver` (módulo "Administración" del catálogo; también en `ListaUsuario::$permisos`). Plan en `docs/plan-admin.md`.
- Pestañas: Resumen, Auditoría, Accesos, Sistema. `App\Listeners\RegistrarAcceso` guarda `login` / `login_fallido` en `audits` (descubierto solo por Laravel: no registrarlo a mano, duplica).
- `/` ahora redirige a `/login` (se borró `welcome`); el layout de auth tiene fondo y entrada animados.
- Pendiente: los `Pase` de expedientes no se auditan (verificar el modelo); commits sin hacer.

- Ingresos a oficina: `/expedientes/ipv/ingresos` (+ `/csv`), `ExpedientesIpv::ingresosAOficina()`, lee pases de mitivdb (solo lectura). Cuenta cada expediente una vez; tope 20 mil pases; período máx. 1 año.

## Resoluciones ↔ expedientes (2026-10-14)
- Toda resolución exige un expediente que exista en mitivdb (`ExpedientesIpv::resumenPorNumero`): al crear (formulario y modo personalizado/plantilla, que ahora tienen campo de expediente) y al editar si se cambia el número. Aviso en vivo bajo el campo.
- Migración `permitir_varias_resoluciones_por_expediente`: `numero_exp` deja de ser único (antes el modo personalizado inventaba un número al azar). Hay que correr `migrate` en producción.
- Vista previa: "×" por artículo de RESUELVE; los siguientes se renumeran (`Services/Resoluciones/Articulos`, estado `articulosQuitados`). También afecta lo que se guarda. Rectificación: el artículo citado lleva `data-art-fijo` y no cuenta.
- Ficha IPV: sección "Resoluciones" con PDF (solo oficina dueña). Listado de resoluciones enlaza al expediente.
- Pendiente: reporte de resoluciones viejas cuyo `numero_exp` no existe en mitivdb.

## Paridad con el 95 y mejoras (2026-10-14, tarde)
Plan: `docs/plan-paridad-95.md`. Rama `feature/modulo-rrhh` (subida a origin).
- **Pases emitidos** (`/expedientes/ipv/pases-emitidos`, CSV e impresión A4) sobre la vista `expediente_pases_origen` de mitivdb (origen = oficina del pase anterior). **Ingresos a oficina** ahora también se imprime (`InformesExpedientesController`).
- **Expedientes agregados** (`expediente_adjuntos`) en la ficha y la carátula impresa: recorrido iterativo con control de ciclos (`ExpedientesIpv::adjuntos`).
- **Reportes RRHH nuevos**: inasistencias, cumpleaños (solo día y mes; solo RRHH), antigüedad con reconocimientos, listado de personal. Todos con CSV.
- **Resoluciones sin expediente**: `php artisan resoluciones:sin-expediente [--csv=archivo]` y conteo en Admin → Sistema. Solo informa, no corrige.
- **Seguridad**: `App\Support\Csv` (neutraliza = + - @ tab CR; usado en todos los CSV), `Auditable` no guarda claves/ocultos y el panel Admin los enmascara, `RegistrarAcceso` no guarda lo tipeado si no es correo, `Pase` de SiRex ahora se audita, `admin_ver` solo lo otorga/quita quien ya lo tiene.
- **Logo**: símbolo del IPV (`public/images/logo-ipv-simbolo.png`, recortado de `Logo-ipv.png`) en login y sidebar. Requiere `npm run build`.
- **404** con el diseño animado.
- **Demo**: `APP_URL` se toma de `~/sirex-demo/app_url` si existe (hoy `http://192.168.1.69:8012`); clave de `demo@sirex.test` aleatoria en `~/sirex-demo/clave_demo.txt` (no está en el repo).
- **No se hizo**: `expediente_ver` por defecto para usuarios nuevos. `expediente_ver` NO está acotado a la oficina propia (da consulta de todo el IPV), así que darlo por defecto abriría datos de ciudadanos; decidir con el usuario.
- **Sigue pendiente**: Personas / Soluciones habitacionales / Novedades del 95 (fuera de alcance hasta que el área lo pida); migrar en producción `2026_10_14_100000_permitir_varias_resoluciones_por_expediente`.
