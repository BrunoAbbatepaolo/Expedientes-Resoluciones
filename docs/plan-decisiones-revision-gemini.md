# Decisiones sobre la revisión de Gemini (2026-12-17)

Respuestas del usuario a los puntos que dependían de una decisión.

## 1. Numeración de resoluciones

- Despacho es la única que numera, pero tiene que poder sumarse otra oficina si hace falta.
- Si una oficina que no numera envía una resolución a una numeradora para que le pongan el número, la numeradora **solo
  asigna el número** (no edita el texto) y la **devuelve** a la oficina que la creó.

Cambios:
- `Oficinas::alternarNumeradora`: deja de ser exclusiva (marcar una no desmarca las otras).
- `CircuitoPases::enviar`: sin número se puede enviar si el destino es una numeradora (además de las notas).
- Nueva acción `CircuitoPases::numerarYDevolver(pase, numero)`: solo la oficina numeradora destino de un pase activo,
  valida con `Numeracion::error` (con bloqueo para no repetir número), guarda el número, cierra el pase
  (finalizado) y crea el pase de vuelta a la oficina origen.
- Arreglo relacionado: un pase finalizado deja de contar como activo (`paseActivo`, `recibidaPor`, `ACTIVOS` en la
  lista), así la oficina dueña puede volver a editarla/enviarla.

## 2. Recibir resoluciones

- Quien recibe solo ve, acepta, rechaza o finaliza; no edita. **Ver alcanza** para aceptar/rechazar/finalizar.
- Enviar pases sigue pidiendo `resolucion_editar` (ya es así en `CircuitoPases::oficinaDe`).
- Sin cambios de código salvo tests que lo fijen.

## 3. Asistencia

- Turno tarde sin fichar: queda "Incompleto" (sin cambios).
- **Horas devueltas (contratados):** un contratado puede quedarse después de su horario para devolver horas.
  - Cuenta el tiempo entre el fin del horario y la última fichada, en días presentes o tarde: **desde 1 h y como
    mucho 2 h por día, en horas enteras** (confirmado 2026-12-17; `SIREX_RRHH_DEVOLUCION_MINIMO_DIA`/`_MAXIMO_DIA`). Cada falta: 300 min.
  - Solo contratados (`sirex.rrhh_situaciones_contratado`).
  - **Mismo mes:** las horas del mes solo compensan faltas de ese mes.
  - Solo faltas calculadas por SiRex (las registradas por RRHH en mitiv se corrigen allá, tipo COMPENSATORIO).
  - **RRHH aprueba:** con 5 h disponibles en el mes, RRHH (rrhh_editar) elige una falta del mes y la compensa; el día
    queda justificado "Compensada con 5 h devueltas". Se puede deshacer. El sistema viejo no se toca.
  - Tabla SiRex `rrhh_compensaciones_horas` (empleado_id, fecha_falta, minutos, user_id), detrás de
    `SIREX_RRHH_JUSTIFICACIONES` como las justificaciones.

## 4. "Mi oficina" rechaza expediente cargado por otra

Sin cambios: se rehace con la migración de pases (docs/plan-migracion-expedientes.md).

## Estado (2026-12-17)

Implementado 1, 2 (sin cambios de código) y 3, con tests (suite completa: 525 OK). Pendiente: commit, migración
`rrhh_compensaciones_horas` en producción y `npm run build`. Personalizadas y PDF subidos enviados a numerar
(**opción b**, confirmada): el número queda en los datos y la oficina dueña ve "Falta el número en el texto" con
Corregir (o subir el PDF desde Modificar datos) y "Ya lo corregí" (`resoluciones.numero_falta_en_texto_at`).
