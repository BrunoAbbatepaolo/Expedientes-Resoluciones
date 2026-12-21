# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Personal administrativo del IPV Tucumán** (Instituto Provincial de Vivienda), en PC de escritorio en su oficina:
  registra ingresos/egresos y pases de expedientes entre oficinas, redacta, numera e imprime resoluciones y las pasa
  a otras oficinas (bandeja de entrada/salida).
- **RRHH**: controla asistencia (marcaciones de reloj, tardanzas, faltas, justificaciones), vacaciones y legajos.
- **Empleados** (autoservicio MiRRHH): consultan sus propias marcaciones, faltas, tardanzas y vacaciones sin pedirlo a RRHH.
- **Administradores**: usuarios, oficinas y permisos finos por oficina.

## Product Purpose

SiRex reemplaza el cuaderno manual de cada oficina y, progresivamente, el sistema viejo "mitiv". Éxito significa:

- **Trazabilidad**: saber dónde está cada expediente/resolución, quién lo recibió, quién lo aceptó y cuándo (auditoría completa).
- **Rapidez de carga**: menos clics y tipeo que mitiv para pases y resoluciones.
- **Autoservicio del empleado**: faltas, tardanzas, marcaciones y vacaciones visibles para el propio empleado.
- **Documentos oficiales**: resoluciones impresas con formato oficial correcto (A4, logos institucionales).

## Positioning

Sistema interno del IPV Tucumán, hecho a medida de sus circuitos reales (oficinas, archivos propios de cada oficina,
numeración de resoluciones, reglas de asistencia de RRHH). Hoy lee los expedientes de mitiv; a futuro los expedientes
se crearán directamente en SiRex y mitiv quedará reemplazado por completo.

## Operating Context

- Uso diario en oficina, jornada laboral, PC de escritorio; el diseño igual debe funcionar en celular (mobile-first).
- Circuito de pases: una oficina envía, la receptora acepta o rechaza (con motivo) y finaliza; las oficinas tienen
  su propio archivo donde va lo finalizado. Un usuario puede pertenecer a más de una oficina (ej. oficina + archivo).
- Resoluciones: plantillas por tipo, autocompletado desde PDF/Word, numeración `nnnn/aaaa` o `nnnn/aa`, impresión A4.
- RRHH: marcaciones de relojes; reglas propias (3 tardanzas en el mes = 1 falta; ingreso sin egreso = falta
  justificable y aprobable por RRHH; contratados sin vacaciones fijas, días otorgados por resolución).

## Capabilities and Constraints

- Laravel 13 + Livewire 4/Volt + Alpine + Tailwind v4. Locale es-AR.
- mitiv (PostgreSQL) es solo lectura. Oficinas duplicadas en mitiv (nombres que difieren por un punto) no se traen.
- Permisos propios por oficina (`CatalogoPermisos`): ver / editar / imprimir / exportar por módulo. Cada pantalla
  y acción respeta el permiso; lo que no se puede hacer no se muestra.
- Datos sensibles (RRHH) ocultos por defecto, con control para mostrar/ocultar.
- Multi-oficina: un usuario puede estar en varias oficinas, con permisos distintos en cada una; elige la oficina
  desde la que actúa con un selector que vale para toda la sesión.
- Abierto: migración completa desde mitiv (crear expedientes directamente en SiRex).

## Brand Commitments

- Nombre: **SiRex**. Institución: IPV Tucumán / Gobierno de Tucumán.
- Logos obligatorios: `public/images/Logo-ipv.png`, `logo-ipv-simbolo.png`, `logo-provincia.png`,
  `GOBIERNO_DE_TUCUMÁN_LOGO HORIZONTAL_CURVAS-01.png`, `logo-despacho.png`.
- Colores institucionales IPV (azul, dorado, magenta), ya definidos como tokens `--color-ipv-*` en `resources/css/app.css`.
- Voz: español rioplatense (voseo), claro y administrativo, sin tecnicismos.

## Evidence on Hand

- Datos reales de expedientes y RRHH en mitiv (solo lectura). No hay testimonios ni métricas de uso: no inventarlas.

## Product Principles

1. La trazabilidad no se negocia: toda acción queda registrada con usuario, oficina y momento.
2. Menos pasos que mitiv: cada pantalla resuelve una tarea frecuente con el mínimo de clics.
3. El permiso define lo visible: nadie ve botones o datos que no puede usar.
4. El empleado se entera solo: su situación (faltas, tardanzas, vacaciones) está a la vista sin intermediarios.
5. Lo impreso es oficial: los documentos respetan el formato institucional.

## Accessibility & Inclusion

- Hay usuarios mayores: buen contraste y letra legible por defecto.
- Requisito: en los ajustes del perfil, cada usuario puede activar un **modo de mayor legibilidad** (hoy no existe).
