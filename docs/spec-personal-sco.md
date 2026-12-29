# Personal del SCO dentro de SiRex — diseño

**Fecha:** 2026-12-28 · **Estado:** propuesta, a aprobar · **Rama:** `feature/personal-sco`

Fuentes (proyecto Anita, solo lectura): `docs/personal-integracion.md`, `docs/personal-analisis.md`, `docs/revision-personal-hallazgos.md`, `src_personal/`, `web_pagos_laravel/app/app/Personal`.

## 1. Qué y por qué

La oficina de Personal trabaja sobre todo en el SCO (DataFlex, `/u/personal`). Sus legajos, novedades de haberes y familiares están ahí más completos que en mitiv. SiRex tiene que traer esos datos y, más adelante, reemplazar esos programas.

**Decidido por Bruno:** primero consulta con importación periódica; después, en una fecha acordada, Personal pasa a cargar en SiRex.

**Metas:** ver en SiRex los datos del SCO; tener las funciones de carga y los listados; poder cortar sin afectar haberes.

**Fuera de alcance:** liquidar sueldos; escribir en el SCO o en mitiv; cambiar cómo se calcula la asistencia.

**Sería un fracaso si:** hay dos lugares de carga a la vez, un dato se pisa sin que nadie lo vea, o un cierre mensual sale distinto del SCO.

## 2. Quién manda en cada dato

Medido el 2026-12-28 con la exportación de septiembre y mitiv en vivo.

| Dato | Manda | Por qué |
|---|---|---|
| Legajo, bajas, categoría | SCO | Es donde carga Personal. 458 activos en los dos; 455 coinciden por DNI y legajo |
| Retenciones y asignaciones | SCO | 301.530 filas en la exportación; las de mitiv se cortan en 2019 |
| Familiares | SCO | 935 contra 26 |
| Tablas (oficinas, códigos, categorías) | SCO | Solo para este módulo; no reemplazan al catálogo de RRHH |
| Inasistencias, licencias, fichadas, horarios | mitiv | Al día. En el SCO casi no hay desde 2020 |
| Horas extras, inasistencias viejas | SCO, histórico | Último dato 2008 y 2020 |

**Diferencias de legajo** (sobre 455): 119 fechas de ingreso, 24 nombres, 7 nacimientos, 5 CUIL y 393 domicilios (parte puede ser formato). **Vale el SCO** (decisión del 2026-12-29): SiRex muestra su dato y Diferencias queda como lista de lo que está mal en mitiv. La antigüedad y las vacaciones usan juntos el ingreso y los servicios públicos reconocidos del SCO; mezclarlos con los de mitiv da mal.

## 3. Formas de construirlo

| Opción | A favor | En contra |
|---|---|---|
| **A. Tablas propias en SiRex + importador (elegida)** | Tipos e índices reales, auditoría, no depende de otra app, sirve igual antes y después del corte | Hay que adaptar las clases de Anita |
| B. Leer en vivo el MySQL de Anita | Lo más rápido | Todo es texto sin índices; SiRex depende de otra app que además escribe ahí |
| C. Reemplazar toda la fuente de RRHH (`SIREX_RRHH_FUENTE=sirex`) | Un solo modelo de empleado | Mezcla con asistencia, que hoy anda bien con mitiv; mucho más grande |

La opción A es propuesta mía. Se reutilizan de Anita las reglas ya revisadas (antigüedad, escalafón, catálogo de 16 reportes, validaciones), adaptadas a las tablas nuevas.

## 4. Datos

Conexión `mysql_admin`, prefijo `personal_`:

| Tabla | Origen | Clave única |
|---|---|---|
| `personal_empleados` | `demp` + `empbaj` | situación + legajo + estado (activo/pasivo) |
| `personal_novedades` | `noreas` | año + mes + situación + legajo + código |
| `personal_codigos` | `retasi` | código |
| `personal_familiares` | `asig` | situación + legajo + código + CUIL |
| `personal_oficinas` | `oficina` | código + subcódigo |
| `personal_categorias` | `imca` | categoría |
| `personal_inasistencias`, `personal_tipos_inasistencia` | `ausen`, `codigo` | solo consulta |
| `personal_horas_extras` | `hsex` | solo consulta |
| `personal_importaciones` | — | una fila por corrida |
| `personal_rechazos` | — | fila original, tabla y motivo |

- Fechas `date`, importes `decimal(14,2)`, nombres de columna claros (`fecha_ingreso`, no `FECING`). La equivalencia sale de `personal-integracion.md` §3.
- **El mismo legajo en otra situación es otra persona:** siempre se busca por situación + legajo.
- `mitiv_empleado_id` (nullable) vincula con RRHH solo si coinciden **DNI y legajo**. Lo demás va a Diferencias; no se adivina.
- Los 9 casos que están a la vez en activos y pasivos se importan en los dos estados y se listan para revisar.
- `OBSPRIV` con el cartel "ALTA" o "MODIFICACION O BAJA" se guarda vacío.
- Los datos imposibles no se corrigen solos. Una fila con período inválido (3.498 novedades) va a `personal_rechazos`; una fecha rota se deja vacía y se anota.
- Novedades sin empleado (28.407 de las válidas) o con código inexistente se conservan y se marcan: son historial.
- `banco` y `cpa` no se importan en esta etapa.

## 5. Importación

`php artisan personal:importar {carpeta} --fecha-datos=AAAA-MM-DD --servidor=101 [--simular]`

1. Lee los TSV de la exportación y controla que la cantidad de columnas sea la esperada.
2. `--simular` informa altas, cambios, bajas y rechazos sin grabar.
3. Graba en una transacción. Repetirla no duplica.
4. Si una tabla viene vacía o con 5 % menos de filas que la anterior, se detiene.
5. Guarda origen, fecha de los datos y cantidades. Las pantallas muestran siempre **"Datos del SCO al dd/mm/aaaa"**.
6. No corre en modo `carga`: pisaría lo cargado en SiRex.

**La exportación que existe no sirve como definitiva:** es de septiembre y del `.103`, documentado como pruebas. Alcanza para construir y probar. Falta resolver cómo exportar del `.101`, el oficial (§9).

## 6. Pantallas

Grupo **Personal (haberes)** en el menú, separado de RRHH:

| Pantalla | Contenido | Reemplaza |
|---|---|---|
| Legajos | Búsqueda; ficha con datos, cargo, servicios reconocidos, complementarios, familia, novedades; activos y pasivos | `demp24bb`, `demp10`, `asig`, `empbaj11`, `actpas`, `pasact` |
| Novedades | Retenciones y asignaciones por mes; carga, carga por archivo y baja masiva | `novret`, `novasi`, `leereas14`, `bareas` |
| Tablas | Oficinas, códigos, categorías; no deja borrar lo que está en uso | `ofic24aa`, `retasi`, `imca` |
| Reportes | 16 reportes con filtros, impresión A4 y CSV | unos 75 listados |
| Diferencias | SCO contra mitiv, con marca de "revisado" y quién | nuevo |

La ficha de RRHH suma un enlace al legajo de Personal cuando hay vínculo y permiso.

**Archivo mensual:** los listados `lisret19` y `lisasi19` generan archivos de texto (en el SCO hay uno por mes: `noveMMAA.txt`, `novaMMAA.txt`). SiRex tiene que generarlos con el mismo formato antes del corte, si alguien los usa como entrada.

**Reglas:** las de `personal-integracion.md` §4, sin repetir los errores del SCO listados en §4.7. Al pasar a pasivo no se pierde ningún dato, porque es la misma tabla.

## 7. Permisos, auditoría y modo

- `SIREX_PERSONAL_MODO=apagado|consulta|carga`, por defecto `apagado`. En `consulta` las acciones de carga no se muestran y el servidor las rechaza.
- Módulo nuevo en `CatalogoPermisos`: `personal_ver`, `personal_editar` y el extra `personal_administrar` (baja masiva, eliminar, importar). Nadie los recibe por tener `rrhh_ver`: acá hay importes de haberes.
- CSV: además, `exportar_listados`.
- Altas, cambios y bajas con `Auditable`. La baja masiva y las importaciones dejan un resumen. Abrir la ficha de otra persona queda registrado.
- Las exportaciones no entran al repo ni a carpetas públicas. Los tests usan datos inventados.

## 8. Etapas

1. **Datos:** tablas, importador y Diferencias.
2. **Consulta** (hecha, 29/12/2026)**:** Legajos, Novedades, Tablas y Reportes de solo lectura. Personal los compara con el SCO.
3. **Carga:** todas las funciones de escritura y el archivo mensual, apagadas en producción.
4. **Corte:** un cierre mensual completo en paralelo con cantidades e importes iguales por código; última importación; modo `carga`; el SCO queda solo para consulta.

**No se construyen hasta confirmar que se usan:** archivos de banco y La Caja (`carban`, `banco`, `lacaja`, `debcaja`: constantes de 2018), marca de subsidio (`dempx`), baja automática de hijos (`bajasig14`), `actasig` y liquidación de horas extras. `actlic` no se porta: SiRex ya calcula las vacaciones.

**Pruebas:** importador (repetido, columnas de más, caída de filas, rechazos), antigüedad y escalafón con los casos de Anita, permisos y modo en cada acción, y totales por mes y código contra el SCO.

## 9. A confirmar

Ninguna frena la etapa 1.

1. **Exportar del `.101`:** el usuario documentado entra directo al menú. ¿Hay otro acceso de solo lectura a `/u/personal`, o una copia reciente como la que se restauró en el `.104` el 23/10? Bloquea usar los datos como oficiales.
2. **¿Quién usa `noveMMAA.txt` y `novaMMAA.txt`?** Bloquea la etapa 4.
3. ¿Personal usa algo de la lista "no se construyen"?
4. Significado de las situaciones `X`, `J` y `D`. Mientras tanto se muestra la letra.
