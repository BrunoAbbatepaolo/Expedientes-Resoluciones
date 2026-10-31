# Plan: 17 correcciones (permisos, reglas, rediseños)

Fecha: 2026-10-29. Estado: **implementados sin commit: 5, 7, 8, 12, 13, 14, 15, 16 (config). DESIGN.md hecho; critique en curso.**

Hecho el 2026-10-29 (segunda tanda):
- 14: Bandeja → pestaña **Rechazadas** (`ResolucionPase::rechazadasDe`: rechazo = último pase y resolución no borrada),
  con motivo, "Corregir" y "Reenviar" (misma oficina y motivo). Menú: el contador suma rechazadas; toast propio
  "Te rechazaron una resolución". Conteos en una sola consulta (`User::resolucionesPorAtender()`).
- 15: tabla `resolucion_versiones` (migración `2026_10_29_110000`) + `Services\Resoluciones\Versiones::modificar()`:
  copia completa antes de cada cambio (modal "Modificar datos" y "Corregir documento"), vinculada al rechazo.
  "Corregir documento" = `CrearResolucion` con `?corregir=id` (plantilla completa o personalizada con diseño;
  las viejas sin tipo solo admiten "Modificar datos"). Historial lista versiones; `resoluciones/{id}/versiones/{v}` las muestra.
  **Cambio de comportamiento**: mientras otra oficina la tiene (enviada o aceptada) no se puede modificar.
- 6/9/10 (critique 22, 25 y 21/40, corregido todo P0-P2): Panel con el tablero IPV primero, KPIs de SiRex renombrados
  ("Registro de mi oficina en SiRex"), sin accesos rápidos ni animación de conteo, tabla sin cortes y con link por teclado;
  Expedientes IPV con fechas etiquetadas, filtros plegables y tarjetas en celular, texto sin contradicción, insignia de días
  neutra/dorada/magenta; Calendario con "Próximo", mes actual marcado, día de la semana, pasados legibles y botones de año.
  General: rótulos del menú a 12 px y sin animación con rebote. DESIGN.md: el ítem activo del menú queda en dorado (excepción).
- RRHH (2026-10-31):
  - 1: datos personales y sensibles ocultos con ojo (componente `x-rrhh.datos-empleado`: Mi RRHH y ficha).
  - 4: `CalculoAsistencia::faltasPorTardanzas()` (SIREX_RRHH_TARDANZAS_POR_FALTA=3) en Mi RRHH, grilla y reporte de presentismo.
  - 17: ingreso sin egreso = falta si no hay fichada desde 60 min antes del fin del horario (se evalúa 30 min después;
    SIREX_RRHH_EGRESO_MARGEN / _ESPERA). Faltas calculadas por SiRex = `justificable`. Justificaciones en
    `rrhh_justificaciones` (mysql_admin): el empleado pide desde Mi RRHH; RRHH con `rrhh_editar` aprueba (presente) o
    rechaza con motivo en Asistencia → Justificaciones; nadie resuelve la propia.
  - 3: contratados (situación 2 y 4, SIREX_RRHH_SITUACIONES_CONTRATADO) sin vacaciones por antigüedad; días otorgados por
    resolución en `rrhh_vacaciones_otorgadas`, cargados desde la ficha (pestaña Licencias) con `rrhh_editar`.
  - 3 y 17 (cargas) detrás de SIREX_RRHH_JUSTIFICACIONES=false; las reglas de tardanzas y de egreso aplican siempre.
  - 11: RRHH con niveles Ver/Editar + extra "Imprimir y reportes" (`rrhh_imprimir`). Migración `2026_10_31_100000`
    se lo da a quien tiene `rrhh_ver` (correr ANTES de desplegar o RRHH pierde Reportes).
- 2 (2026-11-01, rama `feature/multi-oficina`): membresías = filas `oficina_asignada` (la más vieja es la principal);
  permisos con `oficina_id` = solo en esa oficina, null = en todas (`User::permiso()`). Oficina activa en sesión
  (`oficina_activa`, validada contra las membresías; solo para el usuario logueado). Selector "Trabajando en" en el menú
  (POST `oficina.activa`, auditado). Usuarios: agregar/quitar oficinas; permisos con "Aplica a" (por oficina solo
  expediente_*, resolucion_*, exportar_listados). Migración `2026_11_01_100000` normaliza filas viejas y cambia el índice único.
- Expedientes IPV: barra compacta (búsqueda + botones Oficina/Fecha con paneles) y chips de filtros activos.
- Errores: componente `x-pagina-error` (403/404/419/429) y `errors/minimo` sin layout ni base (500/503). 419 de Livewire con cartel propio.
- Rendimiento: `inasistencias` (352 mil filas) y `ausencias` de mitiv sin índice → cada consulta ~70 ms (seq scan).
  Recomendado (lo decide quien administra mitiv): índices (empleado_id, fecha) y (empleado_id, desde).
- Demo: migraciones corridas (respaldo `~/sirex-demo/main.sqlite.bak-2026-10-29`). Producción: falta `php artisan migrate`.

Decisiones del 2026-10-29:
- 16: la IP 172.26.160.1 es solo de la demo en WSL (portproxy). Producción va en otro server: se agregó
  `SIREX_PROXIES_CONFIABLES` (IP del Nginx/Apache) → `TrustProxies::at()` en AppServiceProvider. Vacío = IP de la conexión.
- 8: Ingresos a oficina y Pases emitidos piden `expediente_ver` **y** `exportar_listados` (`User::puedeVerListados()`).
- 13: recibir (aceptar, rechazar, finalizar) alcanza con `resolucion_ver`; enviar/cancelar siguen con editar.
  Constancia: `usuario_recibe_id`, `finalizado_por_user_id` (se muestra en la bandeja) y auditoría del pase.
- 5: migración `2026_10_29_100000`: cod_barrio/cod_casa a texto + columna `barrio`, backfill desde datos.campos.
- 12: el número acepta `nnnn/aaaa` y `nnnn/aa` (mismo correlativo).
- 2: un usuario puede pertenecer a 2+ oficinas (ej. oficina + su archivo propio). Al hacer pase/modificación
  elige desde qué oficina actúa con un **selector grande que vale para toda la sesión**; permisos distintos por oficina
  (ej. editar en su oficina, solo ver en el archivo). Oficinas duplicadas de mitiv (nombres que difieren por un punto) NO se traen.
- 1: datos sensibles en MiRRHH ocultos por defecto con ícono de ojo para mostrar/ocultar.
- 3: contratados sin vacaciones fijas; días otorgados por resolución (carga manual, variable).
- 4: por mes, cada 3 tardanzas = 1 falta (6 tardanzas = 2 faltas). Visible para el empleado.
- 11: permisos RRHH más finos: ver, editar, imprimir (por sección).
- 17: ingreso sin egreso = falta. El empleado justifica; RRHH (con permiso) aprueba (presente) o rechaza (falta).
- 7: "Expedientes ahí" solo con `expediente_ver`; abre Expedientes IPV filtrado sin pestañas y con "Volver a Oficinas" (`?origen=oficinas`).
- 6/9/10: refinamiento puntual, no rediseño completo. `PRODUCT.md` creado (impeccable init). Sigue `document` → `critique`.
- Nuevo (18): modo de mayor legibilidad seleccionable en ajustes del perfil.
- Futuro: crear expedientes directamente en SiRex y reemplazar mitiv por completo.
Stack real: Laravel 13 + Livewire 4/Volt (no Express/Node).

> La rama `feature/resoluciones-plantilla-inline` tiene ~20 commits sin mergear a `main` (pases de resoluciones,
> bandeja, recibir desde la hoja). Los ítems 13/14/15 dependen de ellos: trabajar sobre esta rama o mergear antes.

## Etapas

| Etapa | Ítems | Tipo |
|---|---|---|
| 1 | 16 IP, 5 vivienda, 8 Listados, 13 recibir sin editar | bugs/permisos rápidos |
| 2 | 14 rechazo (ya existe: falta aviso al emisor), 12 formato número (verificar), 15 versionado | resoluciones |
| 3 | 7 Oficinas→Expedientes, 2 multi-oficina | expedientes/oficinas |
| 4 | 1 privacidad MiRRHH, 11 permisos RRHH, 3 vacaciones contratados, 4 tardanzas, 17 marcaciones | RRHH |
| 5 | 6 calendario, 9 Expedientes IPV, 10 dashboard | UI |

---

## Etapa 1 (detalle)

### Ítem 16: IP en auditoría
- Llamadas: `app/Traits/Auditable.php:48`, `app/Models/Audit.php:47`, `app/Listeners/RegistrarAcceso.php:42` → `request()->ip()`.
- Causa: `bootstrap/app.php` no configura `trustProxies`. Detrás de Nginx/Apache/IIS, `ip()` = IP del proxy.
- Segunda causa posible: lo auditado desde consola/cola (ImportarPases, SincronizarRelojes, queue worker) graba `127.0.0.1`.
- Cambio:
  - `config/sirex.php`: `'proxies_confiables' => env('SIREX_TRUSTED_PROXIES', '')` (lista IP/CIDR).
  - `bootstrap/app.php`: `$middleware->trustProxies(at: ..., headers: X_FORWARDED_FOR|...)` leyendo config
    (no `env()` directo: con `config:cache` vuelve null). Alternativa: `TrustProxies::at()` en un provider.
  - **No** usar `at: '*'`: el throttle de login, recuperar clave y `throttle:global` usan `ip()`; con `*` se evade falsificando X-Forwarded-For.
  - Helper único `Audit::ipActual()` → `app()->runningInConsole() ? null : request()->ip()` y usarlo en las 3 llamadas.
- Tests: request con `REMOTE_ADDR` = proxy y `X-Forwarded-For` → audita la IP del cliente; desde IP no confiable → ignora el header.

### Ítem 5: Vivienda en lista de resoluciones
- Render: `resources/views/livewire/resoluciones.blade.php:172-179` muestra `cod_barrio`/`cod_casa`, oculto en mobile (`hidden lg:block`).
- Guardado: `CrearResolucion.php:188-189,472-473` → `datos.manzana`→`cod_barrio`, `datos.lote`→`cod_casa`;
  `:242-243` descarta todo lo no numérico (`ctype_digit`) porque las columnas son `integer`
  (`2025_04_01_123737_create_resolucions_table.php:19-20`). `nombre_barrio` nunca va a columna.
- Resultado: manzanas/lotes con letra ("B", "6A") y el barrio quedan en `datos` y la lista muestra "—".
- Etiquetas inconsistentes: lista dice "Mz./Lote", edición (`:344,348`) y auditoría (`Resoluciones.php:221`) dicen "Barrio/Casa".
- Opciones:
  - (a) Solo vista: fallback a `datos['campos']` (manzana, lote, nombre_barrio). Sin migración; búsqueda (`Resolucion.php:99-100`) y CSV (`ExportarResolucionesController:37-38`) siguen ciegos.
  - (b) **Recomendada**: migrar `cod_barrio`/`cod_casa` a `string(20)` + columna `barrio` (nullable), backfill desde `datos`, quitar `ctype_digit`, vista muestra "Barrio X · Mz. Y · Lote Z" también en mobile. Arregla lista, búsqueda y CSV.

### Ítem 8: Permiso Listados
- Clave real: `exportar_listados` (`CatalogoPermisos.php:67-73`), hoy solo habilita botones CSV.
- Puertas actuales (todas `expediente_ver`):
  - `IngresosOficina.php` mount/render, `PasesEmitidos.php:35,52`
  - `IngresosOficinaCsvController.php:16` (exige ver **y** listados), `InformesExpedientesController.php:45,77`
  - sidebar `components/layouts/app/sidebar.blade.php:106` (todo el grupo Expedientes), `components/expedientes-tabs.blade.php` (4 pestañas sin condición)
  - links a `expedientes.ipv.ficha` desde las filas (403 si solo tiene listados)
- Cambio: método `User::puedeVerListados()` = `expediente_ver || exportar_listados`; usarlo en las puertas de esas 2 pantallas + imprimir/CSV;
  sidebar muestra el grupo con cualquiera de los dos y solo los subitems permitidos; tabs filtradas; ficha sin link si no tiene `expediente_ver`.
  Actualizar descripción del permiso en el catálogo.
- Tests: `IngresosOficinaTest`, `PasesEmitidosTest`, `SidebarTest`.

### Ítem 13: Recibir resoluciones sin permiso de editar
- Cuello de botella: `CircuitoPases::oficinaDe()` (`app/Services/Resoluciones/CircuitoPases.php:154-162`) exige `resolucion_editar`
  para todo: enviar, cancelar, marcar copia (emisor) y aceptar/rechazar/finalizar (receptor).
- Otras puertas: `Bandeja.php:151` (`puedeActuar`), `PaseResolucionController.php:31`, `ImprimirResolucionController.php:51-54`.
- Inconsistencia: Bandeja busca oficina con `oficinaIdPara('resolucion_ver')`, Circuito con `'resolucion_editar'`.
- Cambio:
  - Partir en `oficinaEmisora()` (sigue `resolucion_editar`) y `oficinaReceptora()` (nuevo permiso o `resolucion_ver`, a decidir).
  - `recibir()`/`finalizar()` usan receptora; `enviar`/`cancelar`/`marcarCopiaExpediente` emisora.
  - Bandeja: `puedeRecibir` y `puedeEnviar` separados en la vista. Hoja y controlador de pase: receptora.
  - Si nuevo permiso: extra `resolucion_recibir` en grupo Resoluciones, default en `ListaUsuario.php:44`, presets.
- Tests: `PasesResolucionesTest` (usuario con ver+recibir sin editar acepta/rechaza/finaliza; no puede enviar ni editar).

---

## Etapas 2-5 (hallazgos iniciales, a detallar)

- **14 Rechazo**: ya existe (`CircuitoPases::rechazar`, motivo ≥ 5, modal en Bandeja). Falta definir aviso al emisor (badge/toast/tab "Rechazadas").
- **12 Formato número**: `Numeracion.php:38,72` ya acepta `/aaaa` y `/aa`; `num_res` es `string|max:50`. Necesito el caso exacto que falla.
- **15 Versionado**: auditoría excluye `plantilla`, `documento_html`, `datos` → no sirve de snapshot. Tabla nueva `resolucion_versiones`. Verificar si tras rechazo ya queda editable.
- **7 Oficinas→Expedientes**: `oficinas.blade.php:39` linkea a `expedientes.ipv?oficina=` sin chequear `expediente_ver`. Revisar overlay en `ConsultaIpv`.
- **2 Multi-oficina**: `User::oficinaAsignadaId()` devuelve una sola; la usan visiblesPara, Bandeja, Circuito, Expedientes. Cambio grande de modelo de datos.
- **1 MiRRHH**: auditar props públicas de `App\Livewire\Rrhh\MiRrhh` (viajan en el snapshot de Livewire).
- **11 Permisos RRHH**: hoy `rrhh_ver` + extras `rrhh_sensibles`, `rrhh_horarios`, `rrhh_confirmar_pedidos`; presets `rrhh_personal`, `rrhh_jefatura`.
- **3 / 4 / 17**: `CalculoVacaciones`, `CalculoAsistencia`, `Services/Rrhh/Relojes`. Reglas a definir con RRHH (mitiv es solo lectura: tardanzas→falta sería cálculo de SiRex).
- **6 / 9 / 10**: `rrhh/calendario.blade.php`, `consulta-ipv.blade.php`, `DashboardPanel`. Con impeccable: `init`
  (PRODUCT.md, entrevista) → `document` (DESIGN.md desde los tokens `ipv-*` y clases `sirex-*` actuales) →
  `critique` de cada pantalla → refinar (`layout`/`polish`) o rediseñar. Modo Operate (app interna).

## Preguntas abiertas
Ver respuesta en la sesión del 2026-10-29 (proxy, Listados, modelo de recepción, opción vivienda).
