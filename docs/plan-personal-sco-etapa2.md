# Personal del SCO, etapa 2 (consulta) — plan de implementación

> **Para quien lo ejecute:** SUB-SKILL REQUERIDA: `superpowers:executing-plans` o `superpowers:subagent-driven-development`, tarea por tarea.

**Objetivo:** que Personal pueda consultar en SiRex, sin entrar al SCO, los legajos, las novedades de haberes, las tablas y los listados.

**Arquitectura:** pantallas Livewire de solo lectura sobre las tablas `personal_*` que llena `personal:importar`. Los listados salen de un catálogo (datos) y un motor que filtra, ordena, agrupa y suma; se abren en una hoja A4 o se bajan en CSV. Se adaptan las reglas ya revisadas del proyecto Anita (`web_pagos_laravel/app/app/Personal`).

**Spec:** `docs/spec-personal-sco.md` §6, §7 y §8 (etapa 2). **Etapa 1:** `docs/plan-personal-sco-etapa1.md` (cómo correr los tests, restricciones globales: valen las mismas).

## Decisiones

- **Solo lectura.** Ninguna pantalla nueva tiene acciones que escriban, tampoco en modo `carga`: eso es la etapa 3.
- **Acceso:** módulo visible y `personal_ver`, controlados en cada pedido. CSV: además `exportar_listados`.
- **Ficha abierta = acceso registrado** en `personal_accesos` (tabla nueva): quién, situación, legajo y cuándo.
- **Las reglas del SCO se respetan** (antigüedad con año de 365 y mes de 30, escalafón al 2 %, 0,81 con vales). La antigüedad de RRHH usa otra regla: no se toca.
- **Nombre en novedades y familiares:** por situación + legajo; si está activo y pasivo (9 casos), vale el activo. No se usa `join`, que duplicaría filas e importes.
- **Período inicial de Novedades:** el último con datos que no pase la fecha de la exportación. En el SCO hay períodos cargados hasta 2055.
- Los importes de retenciones y asignaciones no se suman entre sí. Los códigos que no están en la tabla se informan aparte.
- Un filtro inválido en la dirección da error 422: ignorarlo mostraría más gente de la pedida.
- La hoja para imprimir muestra hasta 5.000 filas y lo avisa; las sumas y el CSV incluyen todas.

## Puntos de revisión

1. El mismo legajo en otra situación es otra persona: ni la ficha ni un listado mezclan sus novedades (tareas 2 y 3).
2. Una persona activa y pasiva a la vez no duplica importes (tarea 1).
3. `rrhh_ver` no abre ninguna pantalla ni reporte (tareas 2 a 5).
4. Un texto del SCO que empieza con `=` no se ejecuta en Excel, y un importe negativo sigue siendo número (tarea 5).
5. Una fecha vacía no rompe edad, antigüedad ni orden (tarea 1).

## Tareas

### 1. Cálculos y motor de reportes
`app/Services/Personal/{Situaciones,Antiguedad,Escalafon}.php`, `app/Services/Personal/Reportes/{Reporte,Catalogo,Filtros,Columnas,Contexto,Motor}.php`.
Tests: `tests/Unit/Personal/CalculosTest.php`, `tests/Feature/Personal/MotorReportesTest.php`.
- [x] Tests · [x] código · [x] en verde · [x] commit

### 2. Legajos y ficha
`app/Livewire/Personal/{Legajos,FichaLegajo}.php`, `Concerns/SoloPersonal.php`, `app/Services/Personal/CamposFicha.php`, modelo y migración `personal_accesos`, enlace desde la ficha de RRHH.
Tests: `tests/Feature/Personal/LegajosTest.php`.
- [x] Tests · [x] código · [x] en verde · [x] commit

### 3. Novedades
`app/Livewire/Personal/Novedades.php`. Filtros por mes, tipo, situación, código y persona; total de retenciones y de asignaciones.
Tests: `tests/Feature/Personal/NovedadesTest.php`.
- [x] Tests · [x] código · [x] en verde · [x] commit

### 4. Tablas
`app/Livewire/Personal/Tablas.php`: oficinas, códigos, categorías y tipos de inasistencia.
Tests: `tests/Feature/Personal/TablasPantallaTest.php`.
- [x] Tests · [x] código · [x] en verde · [x] commit

### 5. Reportes
`app/Livewire/Personal/Reportes.php` (elegir y filtrar), `app/Http/Controllers/Personal/ReporteController.php` (hoja A4 y CSV).
Tests: `tests/Feature/Personal/ReportesPantallaTest.php`.
- [x] Tests · [x] código · [x] en verde · [x] commit

### 6. Comprobar con datos reales y cerrar
- [x] Totales por mes y código contra los TSV, con un cálculo independiente.
- [x] Migrar la demo (con respaldo), revisar en navegador: escritorio, celular, claro y oscuro.
- [x] Todos los tests, Pint y PHPStan. `HANDOFF.md`, spec y Vault.

## Resultado (2026-12-29)

- Los tests se escribieron antes que las pantallas, pero no se corrieron en rojo uno por uno. A cambio se probaron cuatro errores a propósito (nombre del pasivo, sin permiso, CSV sin permiso, ficha sin situación) y los tests los detectan.
- Totales iguales al cálculo independiente sobre los TSV: 300.645 novedades en 12.967 pares de mes y código, y antigüedad y escalafón de los 451 activos.
- Agregado tras la revisión: los reportes de novedades y familiares filtrados por legajo también registran el acceso.
- Sin hacer: 183 novedades tienen "ALTA" en observaciones, que parece texto de la pantalla del SCO. Se muestran como están.
