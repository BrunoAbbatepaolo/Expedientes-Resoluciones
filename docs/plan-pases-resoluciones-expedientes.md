# Plan: pases internos unificados (Resoluciones + Expedientes)

Fecha: 2026-10-20 · Estado: **propuesta, sin implementar** · Rama sugerida: `feature/pases-unificados`

## 1. Lo que hay hoy (relevado del código)

| Pieza | Situación actual |
|---|---|
| `pases` (`mysql_admin`) | `expediente_id` **NOT NULL** + FK, `oficina_id` (quién lo tiene tras el pase), `oficina_origen_id`, `oficina_destino_id`, `fecha` (date), `hora`, `observacion`, `folio`, `user_id`, `importado`, `firmado`, `estado` (`pendiente`/`aceptado`). Tiene el **historial importado de mitivdb** (`importar:pases`, `importado=true`, `estado=aceptado`). Modelo `Pase` es `Auditable`. |
| Flujo interno | `Expedientes::abrirPase/confirmarPase/aceptarPase/cancelarPase/getEntrantes`, badge `EntrantesBadge` → `User::pasesPendientesCount()`. Todo detrás de `SIREX_PASES_INTERNOS` (**apagado**: los pases oficiales de expedientes se hacen en el sistema viejo). No existe "rechazar". `cancelarPase()` solo cierra el modal, no cancela nada. |
| `Expediente` (`mysql_admin`) | Solo los cargados en SiRex. Los expedientes reales viven en **mitivdb (solo lectura)**. |
| `Resolucion` | **Conexión por defecto `mysql`** (base `laravel`), **no `mysql_admin`**. Se vincula al expediente por `numero_exp` (string del número de mitiv), no por FK. `numero_resolucion` ya es nullable. `scopeVisiblesPara` = su oficina + las viejas sin oficina. |
| Autorización | `AuthorizesOficina::autorizarResolucion/autorizarExpediente`: el ítem tiene que ser de la oficina del usuario (`oficinaAsignadaId()` u `oficinaIdPara()`). |
| Permisos | Catálogo en `CatalogoPermisos` (módulos con niveles + extras). Hoy: `resolucion_ver/editar`, `expediente_ver/editar`, `exportar_listados`, etc. |

### Dos condicionantes que cambian el diseño
1. **Resoluciones y pases están en bases distintas** (`mysql` vs `mysql_admin`). No puede haber FK entre ellas, ni `whereHas` cruzado. Toda consulta "resoluciones que me pasaron" se hace en dos pasos (ids desde `pases` → `whereIn` en `resoluciones`). Tampoco hay una única transacción: hay que anidar dos (`mysql_admin` adentro de `mysql`) y ordenar las escrituras.
2. **Los expedientes reales no se pueden pasar desde SiRex** (mitivdb es de solo lectura). Un pase interno de expediente solo aplica a los `Expediente` locales. Si se encendiera para los reales, SiRex y el sistema viejo dirían cosas distintas sobre dónde está cada expediente. → Propongo **resoluciones primero** (viven solo en SiRex, no hay conflicto) y expedientes locales con el mismo motor pero detrás de su bandera actual.

## 2. Decisión de estructura: `pases` polimórfica

**Recomendación: extender `pases` a polimórfica** (`paseable_type`, `paseable_id`) en vez de crear `resolucion_pases`.

| | Polimórfica (recomendada) | `resolucion_pases` aparte |
|---|---|---|
| Bandeja unificada | Una consulta, una paginación, un badge | `UNION` de dos tablas o dos listas |
| Lógica (enviar/aceptar/rechazar) | Un servicio, un modelo | Duplicada o con interfaz común |
| Auditoría | Ya existe en `Pase` | Hay que repetirla |
| Riesgo | Migrar una tabla con historial importado (columna nullable + backfill de un `UPDATE`) | Ninguno sobre lo viejo |
| Morph a `resoluciones` en otra base | `morphTo` funciona (cada modelo usa su conexión). `whereHasMorph` no: se consulta en dos pasos | Igual problema |

`expediente_id` se mantiene (nullable) y se sigue llenando en los pases de expediente: `Expediente::pases()`, `Detalles`, la vista "Egresados" e `importar:pases` siguen andando sin cambios. Se agrega `Relation::enforceMorphMap(['expediente' => Expediente::class, 'resolucion' => Resolucion::class])` para no guardar nombres de clase.

## 3. Modelo de datos

### 3.1 La "copia" que viaja y la que queda en el expediente

Cada **pase** mueve **un ejemplar** del trámite de una oficina a otra. Los pases forman un **árbol** con `pase_anterior_id`: el pase que lo originó.

```
Resolución R (sin número), creada por Oficina A
 └─ P1  A → Numeración   motivo=numeracion     (viajan las 2 copias juntas)
     │   aceptado → Numeración asigna N° 123/2026
     ├─ P2  Numeración → Oficina D   motivo=cumplimiento   (copia 1)
     │      aceptado → queda en Pendientes de D (asignado_a_user_id = null)
     └─ (copia 2) agregada al expediente: resoluciones.copia_expediente_at / _user_id
```

- **Dónde está cada ejemplar:** la hoja abierta del árbol. Es un pase `aceptado`, sin pase hijo `enviado`/`aceptado` y con `finalizado_at` en null. Esa hoja es la que aparece en **Pendientes** de su oficina destino.
- **Varias copias de cumplimiento:** la numeradora puede derivar a más de una oficina desde el mismo pase (P2, P2', ...). Cada rama es independiente.
- **Copia que queda en el expediente:** no es un movimiento en SiRex. Viaja físicamente con el expediente, y ese se mueve en el sistema viejo. Se registra como un hecho de la resolución: `copia_expediente_at` y `copia_expediente_user_id`. Se marca con un botón "Agregada al expediente" de la numeradora. La lista y la ficha muestran "Copia en expediente ✓".
  *Alternativa descartada:* modelarla como un pase con motivo `archivo_expediente` y destino = la oficina actual del expediente según mitiv. Exige mapear oficinas de mitiv con SiRex (`oficinas.mitiv_oficina_id`, que no siempre existe) y deja pases a oficinas sin usuarios que nunca se aceptan.
- **Rechazo:** el pase hijo queda `rechazado` con motivo. El pase padre vuelve a ser hoja abierta, así que el ejemplar reaparece en Pendientes de quien lo envió, marcado como "Rechazado por X: motivo". En el primer pase (origen → numeración) no hay padre: la resolución vuelve a la oficina creadora, que la ve en "Enviados" con el rechazo y puede corregir y reenviar.
- **Cancelar:** solo quien envió, mientras el pase siga `enviado`.

### 3.2 Estados del pase

`enviado` (en la bandeja de entrada del destino) → `aceptado` | `rechazado` · `enviado` → `cancelado`.

"En pendientes" no es un estado del pase: se deduce (aceptado + hoja + no finalizado). Así no hay que sincronizar dos estados.

Mapeo de lo existente: `pendiente` → `enviado`; `aceptado` → `aceptado`. Los importados quedan `aceptado` y con `finalizado_at` = `fecha`, para que no aparezcan como pendientes.

## 4. Migraciones

1. **`2026_10_21_100000_pases_polimorficos_y_circuito`** (`mysql_admin`, tabla `pases`):
   - `paseable_type` string(20) + `paseable_id` unsignedBigInteger, nullable al principio, con índice compuesto.
   - `expediente_id` → nullable (se mantiene la FK).
   - `pase_anterior_id` nullable, self-reference, con índice.
   - `motivo` string(30): `numeracion`, `cumplimiento`, `devolucion`, `tramite`. Null en los importados.
   - `user_id` → renombrar a `usuario_envia_id`. Se actualizan `ImportarPases`, `Pase::user()` y `Expedientes`.
   - `usuario_recibe_id` nullable: quien acepta o rechaza.
   - `fecha_envio` datetime y `fecha_recepcion` datetime nullable. `fecha`/`hora` se conservan para el historial importado; los nuevos llenan los dos formatos.
   - `observacion` (ya existe, la de quien envía) + `observacion_recepcion` text nullable (motivo del rechazo o nota al aceptar).
   - `asignado_a_user_id` nullable, para la futura derivación a un empleado.
   - `finalizado_at` y `finalizado_por_user_id` nullable: "Resuelto/archivado" en Pendientes.
   - Backfill en un solo `UPDATE`: `paseable_type='expediente', paseable_id=expediente_id`, `estado` pendiente→enviado, `usuario_envia_id`, y `finalizado_at` en los importados. Después `paseable_*` pasa a NOT NULL.
   - Índices para la bandeja: `(oficina_destino_id, estado)` y `(paseable_type, paseable_id, estado)`.
   - `down()` reversible: borra las columnas nuevas, vuelve los estados y renombra `usuario_envia_id` → `user_id`.
2. **`2026_10_21_100100_numeracion_de_resoluciones_en_oficinas`** (`mysql_admin`, `oficinas`): `numera_resoluciones` boolean, default false. La oficina que lleva el correlativo se marca desde Oficinas. Se admiten varias por si cambia.
3. **`2026_10_21_100200_copia_expediente_en_resoluciones`** (`mysql`, `resoluciones`): `copia_expediente_at` y `copia_expediente_user_id` nullable. También `numerada_at` y `numerada_por_user_id` nullable, para trazar quién numeró sin depender de la auditoría.

No se toca mitivdb.

## 5. Servicio y modelos

- **`App\Services\Pases\CircuitoPases`**: un único lugar con las reglas.
  - `enviar(Model $item, Oficina $destino, string $motivo, ?Pase $anterior, ?string $obs)`
  - `aceptar(Pase, ?string $nota)`
  - `rechazar(Pase, string $motivo)`: el motivo es obligatorio.
  - `cancelar(Pase)`
  - `finalizar(Pase)`
  - `asignarA(Pase, User)`: solo modelo, sin UI en esta iteración.
  - Usa `lockForUpdate` y transacción en `mysql_admin`, como hace hoy `aceptarPase`.
  - Valida que no haya otro pase `enviado` de la misma rama al mismo destino, y que quien envía tenga el ejemplar (que sea hoja abierta en su oficina, o el creador si todavía no hubo pases).
- **`Pase`**:
  - `paseable()` (morphTo), `anterior()`, `siguientes()`, `usuarioEnvia()`, `usuarioRecibe()`, `asignadoA()`.
  - Scopes `entrantesDe($oficinaId)`, `pendientesDe($oficinaId)` (hoja abierta), `enviadosPor($oficinaId)`.
- **`Resolucion`**: `pases()` (morphMany; funciona entre conexiones porque la consulta corre en `mysql_admin`), `estadoCircuito()` (accessor: "Sin enviar", "En numeración", "Numerada", "En D", "Rechazada").
- **`Resolucion::scopeVisiblesPara`**: agrega `orWhereIn('id', $idsRecibidos)`. `$idsRecibidos` sale de una consulta en `mysql_admin`: `paseable_type='resolucion'` con `oficina_destino_id` u `oficina_origen_id` = la mía, y `estado` distinto de `cancelado`. Se cachea por request. Así la numeradora y el destino ven la resolución y su PDF.
- **`AuthorizesOficina`**:
  - `autorizarResolucion(..., 'resolucion_ver')` acepta también si la oficina tuvo o tiene un pase de esa resolución.
  - Editar el contenido sigue siendo solo de la oficina creadora.
  - Nuevo `autorizarPaseEnMiOficina(Pase, string $permiso)`.

## 6. UI (Livewire / vistas / rutas)

| Qué | Cambio |
|---|---|
| **`App\Livewire\Bandeja`** (nuevo, ruta `bandeja`) | Pestañas: **Entrantes**, **Pendientes**, **Enviados**. Cada fila: tipo (resolución o expediente) con ícono y color, número o "Sin número", expediente, origen, quién envió, cuándo y motivo. |
| · Entrantes | **Aceptar** (nota opcional) y **Rechazar** (modal con motivo obligatorio). |
| · Pendientes | Ver PDF; **Asignar número** (solo la numeradora, si no tiene número; sugiere el siguiente correlativo del año, editable y validando que no se repita); **Derivar** (nuevo pase hijo, por ejemplo a cumplimiento); **Agregada al expediente** (copia 2); **Finalizar**. Se muestra "Asignado a: —", preparado para la próxima iteración. |
| · Enviados | Estado de cada pase y **Cancelar** mientras siga `enviado`. Muestra el motivo de los rechazos. |
| `resoluciones.blade.php` | Menú ⋮: "Enviar a numeración" (sin número y sin pase abierto) y "Ver recorrido" (árbol de pases en el modal de historial). Badge de estado del circuito en cada fila. |
| `CrearResolucion` | Después de guardar, opción "Enviar a numeración ahora". |
| Sidebar / badge | `EntrantesBadge` → "Bandeja", con el conteo de entrantes de los dos tipos. `User::pasesPendientesCount()` cuenta `estado=enviado` de cualquier tipo. |
| `Expedientes` | `abrirPase/confirmarPase/aceptarPase` pasan a usar `CircuitoPases`. La vista "Entrantes" redirige a `bandeja?tab=entrantes`. Todo sigue detrás de `SIREX_PASES_INTERNOS`. |
| `Oficinas` (admin) | Interruptor "Numera resoluciones". |
| Ficha de resolución / expediente | Recorrido de pases (árbol). |

Banderas: nueva `SIREX_PASES_RESOLUCIONES` (default false) para encender el circuito de resoluciones sin tocar el de expedientes.

## 7. Permisos

| Acción | Permiso propuesto | Además |
|---|---|---|
| Ver la bandeja | `resolucion_ver` y/o `expediente_ver`: cada pestaña filtra por tipo según lo que tenga | `oficina_asignada` obligatoria |
| Enviar / derivar / cancelar | `resolucion_editar` o `expediente_editar`, según el tipo | Tener el ejemplar en su oficina |
| **Aceptar / Rechazar** | `resolucion_editar` o `expediente_editar`, según el tipo | `oficina_destino_id` = su oficina |
| **Asignar número** | **Nuevo `resolucion_numerar`** (extra del módulo Resoluciones, requiere `resolucion_editar`) | La oficina es `numera_resoluciones`, y el ejemplar está en sus Pendientes |
| Finalizar | `resolucion_editar` o `expediente_editar` | Pendiente en su oficina |
| Asignar a un empleado (futuro) | Futuro `bandeja_asignar` (jefatura) | No se implementa ahora |

Por qué un permiso propio para numerar: el número es oficial y correlativo. No conviene que cualquiera con `resolucion_editar` lo asigne, como pasa hoy con "Asignar número" en la lista. Con el circuito encendido, ese botón de la lista queda solo para quien tenga `resolucion_numerar`.

## 8. Tests (Pest)

- Migración: el backfill deja `paseable` en los pases existentes y los importados no aparecen en Pendientes.
- Circuito completo: crear sin número → enviar a numeración → aceptar → numerar → derivar a D → D acepta → aparece en Pendientes de D → finalizar.
- Rechazo con motivo: el ejemplar vuelve a quien lo envió. Rechazo sin motivo: error de validación.
- Autorización:
  - Otra oficina no puede aceptar.
  - Sin `resolucion_numerar` no se puede numerar.
  - No se puede cancelar un pase ya aceptado.
  - No se puede enviar dos veces la misma rama al mismo destino.
- Visibilidad: la numeradora y el destino ven la resolución y su PDF. Una tercera oficina no la ve.
- Expedientes locales: el flujo actual sigue andando (regresión de `aceptarPase`).
- Bandera apagada: no hay rutas ni botones.

## 9. Orden de trabajo

1. Migraciones + `Pase` + `CircuitoPases` + tests de servicio.
2. Visibilidad y autorización de resoluciones.
3. `Bandeja` (3 pestañas) + badge + sidebar.
4. Integración en la lista de resoluciones y en Oficinas (numeradora).
5. Migrar `Expedientes` al servicio (sin cambiar su comportamiento).
6. Recorrido en fichas y CSV de la bandeja (con `exportar_listados`).

## 10. Decisiones para el usuario

1. **¿Arrancamos solo con Resoluciones?** Los expedientes reales se mueven en el sistema viejo; pasarlos en SiRex duplicaría la información. ¿O los pases de expedientes locales también entran en esta etapa?
2. **¿Una sola oficina numera, o puede haber varias?** (por ejemplo, Despacho y otra).
3. **¿El número lo sugiere SiRex (siguiente correlativo del año) o se escribe a mano?** ¿Con qué formato (`123/2026`)?
4. **¿La copia de cumplimiento puede ir a varias oficinas a la vez?** El diseño lo admite.
5. **¿Rechazar en numeración devuelve a la oficina creadora para corregir el texto?** Así está en el plan.
6. **Copia en el expediente:** ¿alcanza con marcarla ("Agregada al expediente", con fecha y usuario), o necesitan seguirla como un pase?

---

## Decisiones (usuario, 2026-10-20) y diseño final de la etapa 1

1. **Solo Resoluciones.** Los expedientes quedan para después: siguen moviéndose en el sistema viejo. El número de expediente lo pone Mesa de Entradas en mitiv, fuera de alcance.
2. **Una sola oficina numera** (DESPACHO o SECRETARÍA GENERAL). No se fija el nombre en el código: `oficinas.numera_resoluciones` se marca desde Oficinas. Si no hay ninguna marcada, se numera como hasta ahora.
3. **Formato del número:** `nnnnnnn/aaaa`: el número sin ceros adelante (hasta 7 dígitos) y el **año de la fecha de la resolución**. SiRex sugiere el siguiente correlativo del año y se puede editar. El formato y la unicidad se exigen solo en números nuevos o cambiados: los viejos (`2108/26`) se siguen pudiendo editar.
4. **Un solo destino por resolución.** La oficina que envía guarda la constancia: el pase queda en su pestaña "Enviados" con quién lo recibió y cuándo.
5. **La misma oficina crea y numera.** No hay "pase a numeración". El circuito es: DESPACHO crea → numera → envía una copia a la oficina destino → el destino acepta o rechaza → si acepta, queda en Pendientes del destino. Un rechazo vuelve a DESPACHO, que puede reenviar.
6. **Copia en el expediente:** alcanza con marcarla (`copia_expediente_at` y usuario).

### Cambios respecto del plan original
- **Tabla nueva `resolucion_pases`** en la misma base que `resoluciones` (conexión por defecto), en vez de hacer polimórfica `pases`. Motivos:
  - La resolución y su pase quedan en la misma base: hay FK real, una sola transacción y `visiblesPara` sale de una sola consulta con `EXISTS`, así la paginación y los conteos siguen funcionando.
  - `pases` no se toca: tiene el historial importado y la usan `Expedientes` e `importar:pases`.
  - Cuando lleguen los expedientes se evalúa unificar.
- No hay árbol (`pase_anterior_id`): hay un solo destino y la derivación interna queda para después.
- No hay permiso `resolucion_numerar`: numera la oficina marcada como numeradora, con `resolucion_editar`.
- Notas (Aplicar pagos y Reconocimientos): se pueden enviar sin número; el resto necesita número para enviarse.
- Bandera `SIREX_PASES_RESOLUCIONES` (default **true**: no choca con el sistema viejo).
