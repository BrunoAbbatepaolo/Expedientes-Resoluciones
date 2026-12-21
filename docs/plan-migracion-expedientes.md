# Plan: migrar expedientes de mitiv a SiRex

Fecha: 2026-12-14 · Estado: **decidido** (2026-12-14): **A** (SiRex escribe en `mitivdb`) y **pase con aceptación**. Diseño de la aceptación en §6.

## 1. Situación

- Hoy SiRex **solo lee** expedientes de `mitivdb`: consulta, ficha, línea de tiempo, Ingresos a oficina, Pases emitidos, carátula/historial imprimibles.
- Todo lo que **escribe** sigue en mitiv (Laravel 5.2 + AngularJS en `public/frontend`).
- Uso real (consulta de solo lectura, 2026-12-14):

| Dato | Valor |
|---|---|
| Pases últimos 30 días | 8.825 · 94 empleados · 72 oficinas destino |
| Altas últimos 90 días | 2.734 Mesa de Entradas · 112 Secretaría General · 83 RRHH · resto < 10 |
| Pases editados (90 días) | 428 |
| Pases con fecha distinta al día de carga (90 días) | 161 (origen del bug de la planilla) |
| Adjuntos nuevos (90 días) | 234 · relacionados: 0 |

## 2. Qué hace mitiv con expedientes (relevado del código)

| Función | Detalle que hay que copiar |
|---|---|
| **Alta** (`ExpedienteController@store`) | Número **tipeado a mano** y validado como único (`exists/{numero}`). Fecha, hora, folio, tomo, asunto + tipo de asunto, causante (buscar o crear, con tipo de causante), observación. Crea solo el **primer pase a Mesa de Entradas (id 137)** con el empleado que carga. |
| **Pase** (`ExpedientePaseController@store`) | Destino (`expediente_oficinas`, 514, incluye externos), fecha, hora, folios, observación, empleado. **Se propaga recursivamente a los expedientes adjuntos.** Efecto inmediato: no hay "aceptar". |
| **Editar pase** | Cambia fecha/hora/destino/folio/observación y también propaga a los adjuntos (toma el pase del hijo por `id DESC`: mismo tipo de bug que la planilla). |
| **Borrar pase** | `deleteOrCreatePase`: borra o recrea los pases de los adjuntos. |
| **Adjuntar / desglosar** | Adjuntar crea un pase del hijo a la oficina actual de la cabecera. Desglosar quita el vínculo. |
| **Planilla de pases emitidos** | Filtros desde, hasta y oficina origen. Orden: destino, fecha, hora. Máximo 1000 filas. A4 apaisado. Columnas: Origen, Fecha, Hora, Nro, Asunto, Destino, Realizado por, Área, **Firma** (en blanco). |
| **Carátula / historial PDF** | Ya existen en SiRex. |
| **ABM auxiliares** | Oficinas de expediente (+ empleados por oficina en `empleado_expediente_oficinas`), causantes, tipos de causante, tipos de asunto, tipos de trámite, motivos de pase. |

## 3. Paso 0, ya: planilla igual a la de mitiv (no depende de ninguna decisión)

Es lo más usado y lo que no se puede perder.

1. Commitear el arreglo del origen por fecha (`ExpedientesIpv::pasesEmitidos`, hoy sin commitear).
2. Imprimir con el mismo formato que mitiv: A4 apaisado, encabezado IPV, columnas Origen · Fecha · Hora · Nro · Asunto · Destino · Realizado por · Área · **Firma**, orden por destino, fecha y hora.
3. Por defecto: oficina activa del usuario y fecha de hoy (un clic para imprimir).
4. Con esto las oficinas ya pueden usar la planilla de SiRex aunque sigan haciendo los pases en mitiv.

## 4. Fases

### Fase 1 — Pase de expedientes en SiRex
- Botón "Hacer pase" en la ficha y **pase múltiple** (varios expedientes al mismo destino, como se trabaja en mesa).
- Destino: buscador sobre las 514 `expediente_oficinas`.
- Propagación a adjuntos, igual que mitiv, en una transacción.
- Corregir/anular el último pase propio (con auditoría), sin el bug de `id DESC`.
- Al terminar: "Imprimir planilla de hoy".

### Fase 2 — Alta de expedientes
- Formulario: número (con validación de único en vivo), fecha/hora, folio, tomo, tipo de asunto + asunto, causante (autocompletar; alta rápida si no existe), observación.
- Primer pase automático a la oficina que da el alta (hoy fijo a Mesa; Secretaría y RRHH también crean).
- Carátula imprimible al guardar.

### Fase 3 — Adjuntar / desglosar y ABM auxiliares
- Adjuntar y desglosar con la misma lógica de pases.
- ABM de oficinas de expediente, causantes, tipos de asunto/causante/trámite y motivos de pase (solo para administradores).

### Fase 4 — Corte
- Oficina por oficina (si se elige la opción A) o todas juntas (opción B).
- Quitar el alta/pase de expedientes del menú de mitiv cuando todas usen SiRex.

### Requisitos comunes
- Cada usuario de SiRex vinculado a su `empleado_id` de mitiv (por legajo): es el "Realizado por" de la planilla.
- Cada oficina de SiRex vinculada a su `expediente_oficinas` (`oficinas.mitiv_oficina_id`, ya existe; completar las que falten).
- Permisos nuevos: `expediente_pase`, `expediente_alta`, `expediente_admin`.
- Tests de paridad: mismos pases y misma planilla que generaría mitiv para un mismo caso.

## 5. Decisiones pendientes

**A. Dónde se guardan los datos durante la transición** (la más importante)

| | A. SiRex escribe en las tablas de `mitivdb` (recomendada) | B. Corte total a tablas propias de SiRex |
|---|---|---|
| Convivencia | Las dos apps ven lo mismo; se puede pasar oficina por oficina | Todas las oficinas cambian el mismo día |
| Datos | Nada que migrar | Importar 450 mil expedientes y 2,2 M de pases y congelar mitiv |
| Volver atrás | Trivial: se vuelve a usar mitiv | Difícil |
| Costo | Se levanta la regla "solo lectura": usuario de base con permiso de escritura **solo** en las tablas de expedientes. Copiar exactamente los efectos de mitiv (adjuntos, `fecha_hora`) | Proyecto grande y riesgoso con 10 mil pases por mes |

Un corte oficina por oficina con dos bases separadas **no funciona**: los pases cruzan oficinas y un expediente quedaría en dos lugares a la vez.

**B. Pase inmediato o con aceptación**
- mitiv: el pase vale al guardarlo.
- La bandeja interna de SiRex tiene pendiente/aceptado.
- Recomendado: v1 igual que mitiv (inmediato). La aceptación cambia qué significa "emitido" en la planilla y se puede sumar después.

## 6. Pase con aceptación sobre mitiv (diseño propuesto)

mitiv no conoce "pendiente": un pase escrito en `expediente_pases` ya mueve el expediente. Por eso:

1. **Emitir** (SiRex): se guarda en la tabla `pases` de SiRex con `estado = pendiente`, origen, destino, empleado, folios, observación y `emitido_at`. **No se escribe en mitiv.** El expediente queda "en tránsito": SiRex no permite otro pase hasta que se acepte, rechace o cancele.
2. **Aceptar** (oficina destino, en su bandeja): en una transacción se inserta el pase en `mitivdb.expediente_pases` con `fecha_hora` = **momento de emisión** (más los adjuntos, como mitiv), y el pase de SiRex pasa a `aceptado` con el id de mitiv.
3. **Rechazar**: vuelve a la oficina origen con motivo; nada se escribe en mitiv.
4. **Cancelar**: el emisor puede cancelarlo mientras siga pendiente.
5. **Planilla de pases emitidos**: muestra los pases de mitiv **más** los pendientes de SiRex de esa oficina y fecha (marcados "pendiente"). Así la planilla del día sale completa apenas se emiten.
6. **Destino que todavía usa mitiv** (oficina sin usuarios en SiRex o externa): no hay quién acepte. El pase se escribe directo en mitiv, como hoy.
7. **Pases hechos en mitiv hacia oficinas que ya están en SiRex**: ya están hechos; SiRex los muestra como recibidos, sin aceptación.

Riesgo conocido: mientras un pase está pendiente, alguien en mitiv puede pasar el mismo expediente. Al aceptar, SiRex revisa que el último pase en mitiv siga siendo el de la oficina origen; si no, avisa y no escribe.

Se reutiliza la bandeja y el modelo `Pase` de SiRex (hoy detrás de `SIREX_PASES_INTERNOS`, apagado), apuntando a los expedientes de mitiv por `mitiv_expediente_id`.
