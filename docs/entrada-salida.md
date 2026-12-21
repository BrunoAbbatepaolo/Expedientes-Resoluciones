# Entrada y salida: expedientes y resoluciones

Resumen de dónde viene cada dato y por dónde sale, según el código actual (rama `feature/resoluciones-plantilla-inline`).

## Fuentes de datos

| Dato | Dónde vive | Quién lo escribe |
|---|---|---|
| Expedientes, pases entre oficinas, causantes, empleados | **mitivdb** (sistema viejo, PostgreSQL) | El sistema viejo. SiRex solo lee (`ExpedientesIpv`, conexión `pgsql_mitiv`). |
| Expedientes cargados en SiRex | Base SiRex (`mysql_admin`, tabla `expedientes`) | SiRex (`Expedientes`, `ExpedienteForm`). |
| Pases internos (traspasos desde SiRex) | Base SiRex (`pases`) | SiRex, solo si `SIREX_PASES_INTERNOS=true` (`config/sirex.php`). Por defecto está apagado. |
| Resoluciones, PDFs adjuntos, historial | Base SiRex (`resoluciones`, `resolucion_archivos`) y disco privado `local` | SiRex (`CrearResolucion`, `Resoluciones`). |
| Firmantes | Base SiRex (`firmantes`) | Administración → Firmantes. |

Regla general: **mitivdb es de solo lectura para SiRex**. Nada se escribe ahí.

## Expedientes

### Entrada

1. **Cargar un expediente en SiRex**: formulario `ExpedienteForm` → `Expediente::create` en `mysql_admin`. Queda asignado a la oficina del usuario (`oficina_id`).
2. **Pases desde el sistema viejo**: aparecen solos en mitivdb. SiRex los lee con `ExpedientesIpv`:
   - `ingresosAOficina()`: pases a una oficina en un período, sin importar dónde está hoy el expediente. Muestra también de dónde venía (`viene_de`) y cuántas veces entró.
   - `ubicaciones()` y `estaEnOficina()`: dónde está cada expediente ahora (último pase habilitado).
   - `enOficina()`: lo que tiene una oficina con demora.
3. **Pase interno (solo con la bandera encendida)**:
   - `abrirPase()` / `confirmarPase()` (`Expedientes`): el expediente pasa a estado `pendiente` en la tabla `pases`, con `oficina_destino_id`.
   - La oficina destino ve el pendiente en la vista **Entrantes** (`getEntrantes()`).
   - `aceptarPase()`: el expediente cambia de `oficina_id` y se limpia `fecha_salida`.
   - `cancelarPase()` lo cierra sin aceptar.

### Salida

- **Pases emitidos** (`PasesEmitidos`, `pasesEmitidos()`): pases que salieron de una oficina (o de todas) en un período: de dónde a dónde, quién y cuándo. El alta no cuenta, porque no tiene origen.
- **Egresados** (vista de `Expedientes`): expedientes con `fecha_salida` cargada que la oficina ya no tiene.
- **Ficha**: `ficha()` arma la línea de tiempo de los pases del expediente.

### Exportación

| Qué | Dónde | Formato | Permiso |
|---|---|---|---|
| Ingresos a oficina | `expedientes/ipv/ingresos` → CSV / imprimir | CSV (BOM + `;`) o A4 | `expediente_ver` + `exportar_listados` (CSV) |
| Pases emitidos | `expedientes/ipv/pases-emitidos` → CSV / imprimir | CSV o A4 | `expediente_ver` + `exportar_listados` (CSV) |

Los CSV pasan por `Csv::celda()`: las celdas que empiezan con `=`, `+`, `-` o `@` (y tab/CR) se prefijan con `'` para que Excel no las ejecute como fórmula.

Límite: los informes traen como máximo `MAX_PASES_INGRESOS` filas. Si se corta, la pantalla lo avisa (`truncado`).

## Resoluciones

### Entrada

1. **Crear desde plantilla** (`CrearResolucion`, `/resoluciones/crear/{tipo}`):
   - Se elige el tipo (`Tipos::TODOS`) y se completan los datos en el documento (`$datos`).
   - Antes de guardar, el expediente tiene que existir en mitivdb (`resumenPorNumero()`). Si no existe, no se guarda.
   - Al guardar se valida con `Tipos::reglas()` y se crea la fila en `resoluciones`.
2. **Autocompletar desde PDF o Word**: `LectorDocumento` extrae el texto y `AnalizadorResolucion` detecta el tipo y precarga los datos. Solo sugiere; la persona revisa antes de guardar.
3. **Crear desde "Personalizado"**: el texto se edita libre; se limpia con Purifier (`resolucion`) antes de guardar.
4. **Usar como base**: `?base={id}` copia los datos de una resolución de plantilla del mismo tipo, sin número y con fecha de hoy.
5. **Adjuntar PDFs** (`tempArchivos`): se guardan en disco privado con nombre generado (`resolucion_xxx.pdf`), nunca con el nombre del cliente. Se sirven solo por `resoluciones.archivo`, con autorización.
6. **Asignar número después**: si la resolución se creó sin número, se asigna desde la lista ("Asignar número"). Las notas (Aplicar pagos y Reconocimientos) no llevan número.

### Pases entre oficinas (bandeja)

Ver `docs/plan-pases-resoluciones-expedientes.md`. Tabla `resolucion_pases` (misma base que `resoluciones`); servicio `CircuitoPases`.

1. La oficina que crea la resolución (la que numera: `oficinas.numera_resoluciones`) le pone número (`Numeracion`: `nnnnnnn/aaaa`, sugiere el siguiente del año) y la **envía** a una sola oficina destino (menú ⋮ → "Enviar a una oficina"). Las notas se envían sin número.
2. El destino la ve en **Bandeja → Entrantes** y la **acepta** o la **rechaza** con motivo. Rechazada, vuelve al origen, que puede reenviarla.
3. Aceptada, queda en **Pendientes** del destino (`asignado_a_user_id` reservado para derivarla a un empleado) hasta que la **finaliza**.
4. El origen guarda la constancia en **Enviados**. La copia que queda en el expediente se marca a mano ("Copia agregada al expediente").
5. El destino puede ver la resolución, su PDF y sus adjuntos (`scopeVisiblesPara`, `autorizarResolucion` con `resolucion_ver`), pero no editarla.

Bandera: `SIREX_PASES_RESOLUCIONES` (encendida por defecto).

### Salida

- **PDF principal** (`Resolucion::urlPdf()`): `resoluciones/{id}/imprimir`. Imprime el documento fijo guardado en `documento_html` (lo que se generó al guardar). Si no existe, lo vuelve a armar desde la plantilla.
- **Documento fijo** (`regenerarDocumento()`): se arma en el servidor con `Documento::html()` y se guarda con `forceFill()`. No es asignable en masa. Así, cambiar un prototipo no altera las resoluciones ya guardadas.
- **Archivos adjuntos**: `resoluciones.archivo` (PDFs subidos) y `resoluciones.pdf` (PDF cargado desde Editar en resoluciones viejas).
- **Ficha del expediente**: cada resolución abre su PDF (`urlPdf()`).
- **Exportar CSV** (`ExportarResolucionesController`): respeta la búsqueda y el filtro de la lista, y solo muestra la oficina del usuario. Requiere `resolucion_ver` y `exportar_listados`.
- **Historial**: la auditoría (`Auditable`) guarda los cambios de campos de la lista. Excluye `plantilla`, `documento_html` y `datos` porque son columnas grandes.

## Visibilidad

- Resoluciones: `Resolucion::scopeVisiblesPara()` muestra las de la oficina del usuario y las viejas sin oficina.
- Expedientes en SiRex: por oficina (`deOficina`).
- Expedientes en mitivdb: los informes filtran por `expediente_ver`; no hay filtro por oficina del usuario en los informes de ingresos y pases.

## Permisos que intervienen

| Permiso | Qué habilita |
|---|---|
| `expediente_ver` / `expediente_editar` | Ver y editar expedientes; los informes de ingresos y pases |
| `resolucion_ver` / `resolucion_editar` | Ver, crear y editar resoluciones |
| `exportar_listados` | Botones y rutas de CSV/Excel (resoluciones, ingresos, pases, RRHH) |
| `oficina_asignada` | Oficina del usuario (sin ella no se puede crear ni ver nada propio) |

## Puntos a tener en cuenta

- Un cambio en mitivdb no se ve en SiRex hasta que se vuelve a consultar. Algunos resúmenes tienen caché de 5 minutos (`resumenOficina`).
- Los pases internos están apagados por defecto. Si se encienden, conviven con los pases de mitivdb, que siguen siendo la fuente de la verdad para los expedientes del sistema viejo.
- Si mitivdb no responde, crear una resolución falla con mensaje ("No se pudo verificar el expediente"). Las pantallas de informes usan `rescue()` y muestran vacío.
