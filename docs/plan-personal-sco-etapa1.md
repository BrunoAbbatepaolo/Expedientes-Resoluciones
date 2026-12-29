# Personal del SCO, etapa 1 (datos, importador y Diferencias) — plan de implementación

> **Para quien lo ejecute:** SUB-SKILL REQUERIDA: `superpowers:subagent-driven-development` o `superpowers:executing-plans`, tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Objetivo:** importar a SiRex los datos de Personal del SCO, de forma repetible, y mostrar en qué difieren de mitiv.

**Arquitectura:** un lector pasa los TSV exportados a filas con nombre; un mapa declara cómo se convierte cada tabla; un importador compara con lo guardado y aplica altas, cambios y bajas en una transacción. Aparte, un vinculador une con mitiv y un servicio calcula las diferencias.

**Tecnología:** Laravel 13, Livewire 4, Pest, MySQL (`mysql_admin`), SQLite en tests.

**Spec:** `docs/spec-personal-sco.md`. Significado de los campos del SCO: `Anita/docs/personal-integracion.md` §2 y §3.

## Restricciones globales

- No se escribe en mitiv, en el SCO ni en la carpeta Anita.
- `SIREX_PERSONAL_MODO=apagado|consulta|carga`, por defecto `apagado`. Un valor desconocido equivale a `apagado`.
- Permisos `personal_ver`, `personal_editar`, `personal_administrar`. `rrhh_ver` no da ninguno.
- El mismo legajo en otra situación es otra persona: se busca siempre por situación + legajo.
- Un dato imposible no se corrige ni se adivina: se rechaza la fila o se deja vacía la fecha, y se anota.
- Tests con datos inventados. Las exportaciones y los datos reales no entran al repo; las salidas de consola muestran solo cantidades.
- Textos en español, móvil primero. Commits en español (`feat:`, `test:`, `docs:`), sin mencionar a Claude. `commit` y `push` separados; push solo si Bruno lo pide.
- Antes de tocar código existente: `graphify affected "<Clase>"`. Al terminar cada tarea: `graphify update .`

**Correr tests** (PHP solo está en WSL). `<FILTRO>` es el nombre del archivo de test; sin `--filter` corre todo (~15 s). La copia es exclusiva para tests y no lleva `.env`, así no puede llegar a bases reales:

```bash
# Una sola vez (y cuando cambie composer.lock, después de sincronizar la demo):
MSYS_NO_PATHCONV=1 wsl -d Ubuntu -- bash -lc 'mkdir -p ~/sirex-test/storage/logs && rsync -a --delete ~/sirex-run/vendor/ ~/sirex-test/vendor/'

# Cada vez:
MSYS_NO_PATHCONV=1 wsl -d Ubuntu -- bash -lc 'rsync -a --delete --exclude=.git --exclude=node_modules --exclude=vendor --exclude=graphify-out --exclude=".env*" --exclude=.claude --exclude=storage/logs --exclude=bootstrap/cache/config.php /mnt/c/Users/Bruno/Documents/Claude/Expedientes-Resoluciones/ ~/sirex-test/ && cd ~/sirex-test && APP_KEY=base64:$(head -c32 /dev/urandom | base64) php artisan test --parallel --filter=<FILTRO>'
```

Línea de base (2026-12-28, commit `4278bd5`): 600 tests pasan en esta copia, en ~11 s. En `~/sirex-run` falla uno de `ProfileUpdateTest` porque esa copia conserva `delete-user-form.blade.php`, ya borrado del repo: no usarla para tests.

## Puntos de revisión

Casos que más pueden afectar a una persona. Cada uno tiene su test en la tarea indicada.

1. La misma clave está en activos y pasivos (9 casos), o el legajo se repite en otra situación (31): quedan registros separados (tarea 4).
2. La importación falla a la mitad: no cambia ningún dato (tarea 4).
3. mitiv no responde: la importación termina, conserva los vínculos y avisa; la pantalla no se rompe (tareas 5 y 7).
4. Una diferencia marcada como revisada cambia de valor en otra importación: vuelve a aparecer (tarea 6).
5. Una fila trae columnas de más o de menos: se rechaza, no se graba corrida (tarea 2).

## Archivos

| Archivo | Responsabilidad |
|---|---|
| `app/Enums/ModoPersonal.php` | Modo del módulo |
| `app/Services/Personal/Sco/ValorSco.php` | Texto del SCO a valor PHP |
| `app/Services/Personal/Sco/LectorSco.php` | TSV a filas con nombre |
| `app/Services/Personal/Sco/TablasSco.php` | Mapa de las 9 tablas de origen |
| `app/Services/Personal/Sco/ImportadorSco.php` | Comparar y grabar |
| `app/Services/Personal/VinculadorMitiv.php` | `mitiv_empleado_id` |
| `app/Services/Personal/Diferencias.php` | SCO contra mitiv y revisiones |
| `app/Services/Personal/MenuPersonal.php` | Ítems del menú |
| `app/Console/Commands/ImportarPersonal.php` | `personal:importar` |
| `app/Livewire/Personal/Diferencias.php` + vista | Pantalla |
| `app/Models/Personal*.php` | Un modelo por tabla |
| `tests/Support/ExportacionScoFalsa.php` | Arma una carpeta de exportación inventada |

---

### Tarea 1: modo y permisos

**Archivos:** crear `app/Enums/ModoPersonal.php`, `tests/Feature/Personal/ModoYPermisosTest.php`; modificar `config/sirex.php`, `.env.example`, `app/Support/CatalogoPermisos.php` (al final de `modulos()`), `app/Livewire/ListaUsuario.php` (`$permisos`).

**Produce:** `enum ModoPersonal: string { Apagado='apagado'; Consulta='consulta'; Carga='carga'; public static function actual(): self; public function visible(): bool }`

- [ ] **Paso 1: test que falla**

```php
test('el modo sale de la configuración y un valor desconocido apaga el módulo', function (string $valor, ModoPersonal $modo, bool $visible) {
    config(['sirex.personal_modo' => $valor]);
    expect(ModoPersonal::actual())->toBe($modo)->and(ModoPersonal::actual()->visible())->toBe($visible);
})->with([
    ['apagado', ModoPersonal::Apagado, false],
    ['consulta', ModoPersonal::Consulta, true],
    ['carga', ModoPersonal::Carga, true],
    ['cualquiera', ModoPersonal::Apagado, false],
]);

test('los permisos de Personal se apoyan en personal_ver y no en rrhh_ver', function () {
    expect(CatalogoPermisos::normalizar(['personal_administrar']))->toBe(['personal_ver', 'personal_administrar'])
        ->and(CatalogoPermisos::normalizar(['rrhh_editar']))->not->toContain('personal_ver')
        ->and(CatalogoPermisos::porOficina())->not->toContain('personal_ver');
});
```

- [ ] **Paso 2:** correr `ModoYPermisosTest`. Esperado: falla, `ModoPersonal` no existe.
- [ ] **Paso 3: implementar.** `'personal_modo' => env('SIREX_PERSONAL_MODO', 'apagado')`; en `.env.example`, `SIREX_PERSONAL_MODO=apagado`. Módulo `personal`, título "Personal (haberes)", niveles `personal_ver` (Ver) y `personal_editar` (Editar), extra `personal_administrar`, los dos últimos con `requiere => 'personal_ver'`. Descripciones:
  - Ver: "Legajos, familiares y novedades de haberes de todo el personal, con importes."
  - Editar: "Marcar diferencias como revisadas y, cuando se habilite la carga, modificar legajos y novedades."
  - Administrar: "Procesos sensibles: baja masiva de novedades y eliminación de fichas."
- [ ] **Paso 4:** correr `ModoYPermisosTest` y `PermisosModalTest`. Esperado: pasan.
- [ ] **Paso 5: commit** `feat: modo y permisos del módulo Personal`

### Tarea 2: leer la exportación

**Archivos:** crear `ValorSco.php`, `LectorSco.php`, `tests/Support/ExportacionScoFalsa.php`, `tests/Unit/Personal/ValorScoTest.php`, `tests/Unit/Personal/LectorScoTest.php`.

**Produce:**
- `ValorSco::texto(?string): ?string` (recorta; vacío es null), `entero(?string): int`, `referencia(?string): ?int` (0 es null), `decimal(?string): ?string` (dos decimales), `fecha(?string): ?CarbonImmutable`, `fechaRota(?string): bool`, `digitos(?string): ?string`. Todos estáticos.
- `new LectorSco(string $carpeta, ?string $esquema = null)`; `filas(string $tabla): Generator` que entrega `['linea' => int, 'fila' => ?array<string,string>, 'cruda' => string]`, con `fila` null si la cantidad de columnas no coincide.
- `ExportacionScoFalsa::crear(array $tablas): string`: recibe `['demp' => [['SIT' => 'P', 'NLEG' => '984']]]`, completa las columnas que faltan con vacío, escribe las 9 tablas y `create_tables_personal.sql`, y devuelve la carpeta temporal de los TSV.

- [ ] **Paso 1: tests que fallan**

```php
test('fechas del SCO', function (?string $texto, ?string $fecha, bool $rota) {
    expect(ValorSco::fecha($texto)?->toDateString())->toBe($fecha)->and(ValorSco::fechaRota($texto))->toBe($rota);
})->with([
    ['04/09/2026', '2026-09-04', false], ['', null, false], ['  /  /    ', null, false], ['00/00/0000', null, false],
    ['26/04/279', null, true], ['01/02/99', null, true], ['31/02/2020', null, true], ['01/01/1850', null, true],
]);

test('números y textos del SCO', function () {
    expect(ValorSco::entero(' 072'))->toBe(72)->and(ValorSco::entero(''))->toBe(0)
        ->and(ValorSco::referencia('0'))->toBeNull()->and(ValorSco::referencia('19'))->toBe(19)
        ->and(ValorSco::decimal('150.5'))->toBe('150.50')->and(ValorSco::decimal('-20'))->toBe('-20.00')->and(ValorSco::decimal(''))->toBeNull()
        ->and(ValorSco::texto('  PEÑA "X" '))->toBe('PEÑA "X"')->and(ValorSco::digitos('20-11222333-4'))->toBe('20112223334');
});
```

`LectorScoTest`, un test por afirmación:
  - los nombres de columna salen del esquema, aunque cambie el orden;
  - una fila con una columna de menos y otra con una de más dan `fila === null` y la siguiente se lee bien;
  - las comillas se conservan literales;
  - si falta un TSV o el esquema, `RuntimeException` con el nombre del archivo.

- [ ] **Paso 2:** correr `Unit/Personal`. Esperado: fallan por clases inexistentes.
- [ ] **Paso 3: implementar.** `esquema` por defecto: `{carpeta}/../create_tables_personal.sql`. Las columnas son las de cada `CREATE TABLE IF NOT EXISTS`. Archivos en UTF-8, separados por tabulador, sin encabezado: usar `fgets` y `explode`, no `fgetcsv`, porque hay comillas sueltas. Fecha válida: `dd/mm/aaaa` real, entre 1900 y 2100.
- [ ] **Paso 4:** correr `Unit/Personal`. Esperado: pasan.
- [ ] **Paso 5: commit** `feat: lector de la exportación de Personal del SCO`

### Tarea 3: tablas, modelos y mapa

**Archivos:** crear `database/migrations/2026_12_28_100000_create_personal_tables.php`, los modelos, `TablasSco.php`, `tests/Feature/Personal/TablasScoTest.php`.

**Produce:** `TablasSco::todas(): array<string, TablaSco>` con clave = tabla de destino, en el orden de abajo. `TablaSco` es `readonly`: `string $destino`, `list<string> $origenes`, `list<string> $clave` y `Closure $convertir` `(array $fila, string $origen, array $contexto): array{datos: ?array, motivo: ?string, avisos: list<string>}`. `$contexto` trae `empleados` y `codigos`, conjuntos con las claves ya convertidas.

Modelos en `mysql_admin`: `PersonalEmpleado`, `PersonalNovedad`, `PersonalCodigo`, `PersonalFamiliar`, `PersonalOficina`, `PersonalCategoria`, `PersonalInasistencia`, `PersonalTipoInasistencia`, `PersonalHoraExtra`, `PersonalImportacion`, `PersonalRechazo`, `PersonalRevision` (este con `Auditable`).

Las nueve tablas de datos llevan `id`, sus columnas, `huella` char(32), `operador` (`COD`) y `modificado_sco` (`FEC`) si el origen los tiene, y `timestamps`. La clave es índice único. Tipos: T texto, E entero, R referencia, D `decimal(14,2)`, F fecha.

| Destino (origen) | Clave | Columnas (origen) |
|---|---|---|
| `personal_codigos` (`retasi`) | codigo | codigo E, descripcion T (DESCRI), tipo T, porcentaje D (PORCEN), monto D |
| `personal_oficinas` (`oficina`) | codigo, subcodigo | codigo E (CODOF), subcodigo E (CODSUBOF), nombre T (OFI), subnombre T (SUBOF), responsable T (EMPLADO) |
| `personal_categorias` (`imca`) | categoria | categoria E (CATE), basico D, hora_50 D (IMPO50), hora_100 D (IMPO100), minuto_50 D (IMMI50), minuto_100 D (IMMI100) |
| `personal_tipos_inasistencia` (`codigo`) | codigo | codigo E (CODINA), descripcion T (DESC) |
| `personal_empleados` (`demp`, `empbaj`) | situacion, legajo, estado | ver abajo |
| `personal_familiares` (`asig`) | situacion, legajo, codigo, documento | situacion T (SIT), legajo E (NLEG), codigo E, documento T (CUIL, `''` si falta), nombre T (APYNOM), fecha_nacimiento F (FECNAC), sexo T, escolaridad R (ESCOLA), nivel T, grado T, inicio_escolar y fin_escolar booleanos (INIESC y FINESC = `X`), ayuda_escolar R (AYUESC), monto_ayuda D (MONAYU), familia_numerosa R (FLINUM), hijo_menor R (HIJMEN), estado T, observaciones T (OBSER), sin_empleado |
| `personal_novedades` (`noreas`) | anio, mes, situacion, legajo, codigo | anio E (ANO), mes E, situacion T, legajo E, codigo E, cantidad D (CANT), monto D, vence_anio R (VTOANO), vence_mes R (VTOMES), observaciones T (OBSER), sin_empleado, codigo_desconocido |
| `personal_inasistencias` (`ausen`) | situacion, legajo, fecha, codigo | situacion T, legajo E, fecha F (DIA/MES/ANO), codigo E (CODINA) |
| `personal_horas_extras` (`hsex`) | situacion, legajo, fecha | situacion T, legajo E, fecha F, horas_50 E (CAN50), horas_100 E (CAN100), minutos_50 E (MIN50), minutos_100 E (MIN100), importe_hora_50 D (IMP50), importe_hora_100 D (IMP100), importe_minuto_50 D (IMPMI50), importe_minuto_100 D (IMPMI100) |

`personal_empleados`:
- **De los dos orígenes:** situacion T (SIT), legajo E (NLEG), estado (`demp` = `activo`, `empbaj` = `pasivo`), nombre T (APYNOM), fecha_nacimiento F (FECNAC), sexo T (SEX), estado_civil T (ESTCIV), tipo_documento T (TIPDOC), documento T de dígitos (NRODOC), cuil T de dígitos, afiliado_ipss R (NROIPSS), domicilio T (DOM), telefono T (TEL), fecha_ingreso F (FECING), resolucion_ingreso T (RESNUM), oficina R (CODOF), funcion T (FUN), titulo T (TIT), extension_horaria T (HORA), categoria R (CAT), categoria_interina R (CATACT), categoria_complemento R (COMPLE), observaciones T (OBSER), publicos_anios, publicos_meses y publicos_dias E (ANOREC, MESREC, DIAREC), tarjeta T (TAGMAG), haber_bruto, adicional y haber_liquido D (INGRESOS, ADICI, HABLIQ), aporte T, dias_licencia E (DIALIC).
- **Solo `demp`:** codigo_postal T (LIC01), contacto T (OBSSER), inicio_transitoriedad F (FECVIG1), inicio_permanencia F (FECVIG2), vencimiento F (FECVTO), suboficina E (CODSUBOF), funcion_observaciones T (AUX2), titulo_porcentaje D (PORTIT), dedicacion_funcional R (LIC03), extension_anterior R (EXTHOR), permanencia_categoria R (LIC02), permanencia_desde y permanencia_hasta F (PERCAT, PERCATFIN), matricula T (MATRIC), privados_anios, privados_meses y privados_dias E (ANORECP, MESRECP, DIARECP), publicos_observaciones T (OBSPUB), privados_observaciones T (OBSPRIV), vales y bono_maternal booleanos (VALES y BONMAT = `S`), licencias_adeudadas JSON `{"2007": n}` hasta 2017 (LIC07 a LIC17, sin ceros), obra_social T (OBRA), poliza T, aseguradora T (ASEG).
- **Solo `empbaj`:** fecha_baja F (FECBAJ), resolucion_baja T (RESBAJ).
- **Propia de SiRex:** `mitiv_empleado_id` nullable e indexada, fuera de la huella.

Otras tablas:
- `personal_importaciones`: servidor(20), fecha_datos date, user_id nullable, resultado JSON, avisos JSON, timestamps.
- `personal_rechazos`: importacion_id indexado, tabla(20), linea, motivo, gravedad (`rechazada` o `aviso`), fila text.
- `personal_revisiones`: clave(80) única, campo(20), valor_sco, valor_mitiv, nota nullable, user_id, timestamps.

Motivos de rechazo, con texto exacto: `Cantidad de columnas distinta`, `Sin situación o legajo`, `Sin código`, `Período inválido` (año fuera de 1990–2100 o mes fuera de 1–12), `Fecha inválida` (solo inasistencias y horas extras), `Clave repetida`. Aviso sin rechazo: `Fecha rota en <CAMPO>`. Un familiar con código 0 se acepta (hay 34).

- [ ] **Paso 1: tests que fallan** sobre `TablasSco::todas()[...]->convertir`:

```php
test('los campos reutilizados del legajo van a su significado real', function () {
    $r = convertir('personal_empleados', 'demp', ['SIT' => 'P', 'NLEG' => '984', 'LIC01' => '4000', 'LIC03' => '25', 'HORA' => '75',
        'LIC13' => '10', 'LIC14' => '0', 'OBSPRIV' => 'MODIFICACION O BAJA', 'FECVIG1' => '26/04/279', 'CUIL' => '20-11222333-4', 'VALES' => 'S']);
    expect($r['datos'])->toMatchArray(['estado' => 'activo', 'codigo_postal' => '4000', 'dedicacion_funcional' => 25, 'extension_horaria' => '75',
        'licencias_adeudadas' => '{"2013":10}', 'privados_observaciones' => null, 'inicio_transitoriedad' => null, 'cuil' => '20112223334', 'vales' => true])
        ->and($r['avisos'])->toBe(['Fecha rota en FECVIG1']);
});

test('novedades: período inválido se rechaza y lo desconocido se marca', function () {
    $base = ['SIT' => 'P', 'NLEG' => '984', 'ANO' => '2026', 'MES' => '8', 'CODIGO' => '113', 'MONTO' => '150.5'];
    expect(convertir('personal_novedades', 'noreas', ['ANO' => '7201'] + $base)['motivo'])->toBe('Período inválido')
        ->and(convertir('personal_novedades', 'noreas', ['MES' => '70'] + $base)['motivo'])->toBe('Período inválido')
        ->and(convertir('personal_novedades', 'noreas', ['SIT' => ''] + $base)['motivo'])->toBe('Sin situación o legajo')
        ->and(convertir('personal_novedades', 'noreas', $base)['datos'])->toMatchArray(['monto' => '150.50', 'sin_empleado' => true, 'codigo_desconocido' => true]);
});
```

`convertir()` es una función del archivo de test que completa las columnas y usa un contexto vacío. Agregar: `OBSPRIV` = `ALTA` queda null y otro texto se conserva; una inasistencia del 31/02 da `Fecha inválida`; las nueve claves tienen índice único en la base.

- [ ] **Paso 2:** correr `TablasScoTest`. Esperado: falla.
- [ ] **Paso 3:** implementar migración, modelos y mapa. `down()` borra las doce tablas.
- [ ] **Paso 4:** correr `TablasScoTest`. Esperado: pasa.
- [ ] **Paso 5: commit** `feat: tablas de Personal y equivalencia con el SCO`

### Tarea 4: importador y comando

**Archivos:** crear `ImportadorSco.php`, `ImportarPersonal.php`, `tests/Feature/Personal/ImportarPersonalTest.php`.

**Consume:** `LectorSco`, `TablasSco`, `ModoPersonal`.

**Produce:**
- `ImportadorSco::importar(LectorSco $lector, CarbonImmutable $fechaDatos, string $servidor, bool $simular = false): array<string, array{altas: int, cambios: int, bajas: int, iguales: int, rechazadas: int, avisos: int}>`. Lanza `App\Exceptions\ImportacionDetenida`.
- `PersonalImportacion::ultima(): ?self` (mayor `id`).
- Comando `personal:importar {carpeta} {--fecha-datos=} {--servidor=} {--esquema=} {--simular}`.

- [ ] **Paso 1: tests que fallan**, uno por afirmación, con `ExportacionScoFalsa`:
  - primera corrida: altas correctas, una fila en `personal_importaciones` con servidor y fecha;
  - segunda corrida igual: 0 altas, 0 cambios, 0 bajas, mismos `id`;
  - cambia un domicilio, falta un legajo y aparece otro: 1 cambio, 1 baja, 1 alta, y el `id` del modificado se conserva (usar 30 legajos para no activar el control del 5 %);
  - `P-984` activo, `P-984` pasivo y `S-984` pasivo quedan como tres registros;
  - `--simular` devuelve las mismas cantidades y no escribe en ninguna tabla;
  - tabla vacía que antes tenía filas, y 100 filas que pasan a 94: `ImportacionDetenida` y nada cambia; 100 a 95 sigue;
  - una excepción al grabar la última tabla deja todo como estaba, incluidos los rechazos;
  - dos filas con la misma clave: entra la primera y la otra se rechaza con `Clave repetida`;
  - los rechazos de la corrida anterior se reemplazan;
  - modo `carga`: el comando termina con error y no escribe;
  - `--fecha-datos` ausente, inválida o futura, o `--servidor` vacío: error;
  - con el candado tomado: error "Ya hay una importación en curso";
  - la salida no contiene nombres ni documentos de la exportación.
- [ ] **Paso 2:** correr `ImportarPersonalTest`. Esperado: falla.
- [ ] **Paso 3: implementar.** Orden de trabajo:
  1. Leer y convertir todas las tablas antes de escribir. Empleados y códigos van primero porque arman `$contexto`.
  2. `huella` = md5 del JSON de los datos convertidos. Compararla con un mapa clave a `[id, huella]` de lo guardado.
  3. Controlar cada tabla: si había filas y las válidas son 0 o menos del 95 %, detener.
  4. En una sola transacción de `mysql_admin`: insertar altas y borrar bajas de a 500, actualizar cambios por `id`, reemplazar rechazos y grabar la importación.

  Usar el query builder, sin eventos: 300 mil filas no van a `audits`; el resumen queda en `personal_importaciones`. Candado `Cache::lock('personal.importar', 3600)`. Memoria del comando: 768 MB. Mostrar una tabla con las cantidades y los rechazos agrupados por motivo.
- [ ] **Paso 4:** correr `ImportarPersonalTest`. Esperado: pasa.
- [ ] **Paso 5: commit** `feat: comando para importar Personal desde el SCO`

### Tarea 5: vínculo con mitiv

**Archivos:** crear `VinculadorMitiv.php`, `tests/Feature/Personal/VinculadorMitivTest.php`; modificar `ImportarPersonal.php`.

**Produce:** `VinculadorMitiv::vincular(): array{vinculados: int, sin_vinculo: int}`

- [ ] **Paso 1: tests que fallan** con `MitivFalso`:
  - DNI y legajo iguales vincula, aunque el documento tenga puntos o ceros a la izquierda;
  - solo DNI o solo legajo no vincula;
  - dos empleados de mitiv con el mismo DNI y legajo no vincula;
  - activo y pasivo de la misma persona apuntan al mismo empleado;
  - un vínculo que dejó de coincidir se quita;
  - el comando con mitiv caído (borrar la tabla `empleados` del falso) termina bien, conserva los vínculos y muestra "No se pudo vincular con mitiv: los vínculos quedan como estaban";
  - con `--simular` no vincula.
- [ ] **Paso 2:** correr `VinculadorMitivTest`. Esperado: falla.
- [ ] **Paso 3:** implementar con una sola consulta a mitiv: `Empleado::query()->conNivel(NivelDatoRrhh::Personal)`. El comando lo llama después de confirmar la importación.
- [ ] **Paso 4:** correr `VinculadorMitivTest` e `ImportarPersonalTest`. Esperado: pasan.
- [ ] **Paso 5: commit** `feat: vincular los legajos del SCO con mitiv`

### Tarea 6: cálculo de diferencias y revisiones

**Archivos:** crear `app/Services/Personal/Diferencias.php`, `app/Services/Personal/Diferencia.php`, `tests/Feature/Personal/DiferenciasTest.php`.

**Produce:**
- `Diferencia` (`readonly`): `string $clave, string $campo, string $situacion, int $legajo, string $nombre, ?string $valorSco, ?string $valorMitiv, ?int $mitivEmpleadoId, ?PersonalRevision $revision`.
- `Diferencias::CAMPOS`: `['ingreso' => 'Fecha de ingreso', 'estado' => 'Activo / pasivo', 'nombre' => 'Apellido y nombre', 'cuil' => 'CUIL', 'nacimiento' => 'Fecha de nacimiento', 'domicilio' => 'Domicilio', 'sin_vinculo' => 'Solo en el SCO', 'solo_mitiv' => 'Solo en mitiv']`
- `Diferencias::todas(): Collection<int, Diferencia>`; `resumen(): array<string, array{pendientes: int, revisadas: int}>`; `revisar(string $clave, User $user, ?string $nota): void`; `deshacer(string $clave): void`.

Reglas:
- Los campos personales se comparan solo en activos vinculados. Nombre y domicilio, sin acentos, espacios ni signos, en mayúsculas; CUIL, solo dígitos; fechas, por día.
- Si el SCO no tiene el dato, no hay diferencia.
- `estado`: activo en el SCO que no es activo en mitiv, o pasivo en el SCO que sí lo es. Un pasivo no cuenta si otro registro **activo** del SCO apunta al mismo empleado de mitiv.
- `sin_vinculo`: activos del SCO sin `mitiv_empleado_id`. `solo_mitiv`: activos de mitiv sin ningún registro del SCO.
- `clave`: `P-984-activo:ingreso`, o `mitiv-55:solo_mitiv`. No usa el `id` de SiRex.
- La revisión vale mientras no cambien los dos valores guardados.

- [ ] **Paso 1: tests que fallan**, uno por regla, más:

```php
test('una diferencia revisada vuelve a aparecer si cambia el valor', function () {
    $servicio = app(Diferencias::class);
    $servicio->revisar('P-984-activo:ingreso', $this->usuario, 'Vale la del SCO');
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 0, 'revisadas' => 1]);

    PersonalEmpleado::where('legajo', 984)->update(['fecha_ingreso' => '2001-05-02']);
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 1, 'revisadas' => 0]);
});
```

  También: `revisar` con una clave que hoy no es diferencia lanza `ModelNotFoundException`; queda registro en `audits`; `todas()` hace como mucho una consulta a mitiv.
- [ ] **Paso 2:** correr `DiferenciasTest`. Esperado: falla.
- [ ] **Paso 3:** implementar.
- [ ] **Paso 4:** correr `DiferenciasTest`. Esperado: pasa.
- [ ] **Paso 5: commit** `feat: diferencias de legajos entre el SCO y mitiv`

### Tarea 7: pantalla y menú

**Archivos:** crear `app/Livewire/Personal/Diferencias.php`, `resources/views/livewire/personal/diferencias.blade.php`, `resources/views/components/personal/fecha-datos.blade.php`, `MenuPersonal.php`, `tests/Feature/Personal/DiferenciasPantallaTest.php`; modificar `routes/web.php` y `resources/views/components/layouts/app/sidebar.blade.php` (bloque RRHH, líneas 229–256).

**Produce:** ruta `personal.diferencias` en `/personal/diferencias`; `MenuPersonal::para(User $user): list<array{ruta: string, etiqueta: string}>`; `<x-personal.fecha-datos />`, que muestra "Datos del SCO al dd/mm/aaaa (servidor)" o "Todavía no se importaron datos del SCO".

- [ ] **Paso 1: tests que fallan**
  - modo `apagado`: 404 aun con permiso, y el menú no aparece;
  - sin `personal_ver`: 403, incluso con `rrhh_ver`;
  - con `personal_ver`: ve la fecha de los datos y la lista, sin el botón de revisar;
  - `revisar` y `deshacer` llamados directo sin `personal_editar`: 403;
  - con `personal_editar`: marca con nota (máximo 255), desaparece de Pendientes y aparece en Revisadas;
  - cambiar campo, estado o búsqueda vuelve a la página 1;
  - un campo desconocido en la URL usa `ingreso`;
  - con mitiv caído: 200 y el aviso `<x-rrhh.aviso-error>`.
- [ ] **Paso 2:** correr `DiferenciasPantallaTest`. Esperado: falla.
- [ ] **Paso 3: implementar.** Seguir `app/Livewire/Rrhh/Personal.php` y su vista: `sirex-glass-card`, tabla en escritorio, tarjetas en celular, `x-vacio`. Reutilizar `ConAlcance::consultar()`. Boceto:

```
Diferencias SCO / mitiv
Datos del SCO al 15/09/2026 (103)
[Fecha de ingreso 119] [Activo/pasivo 5] [Apellido y nombre 24] [CUIL 5] …
Buscar [________]   (•) Pendientes  ( ) Revisadas
Legajo  Apellido y nombre   SCO          mitiv
P-984   PEREZ ANA           02/05/2001   15/03/2004   [Marcar revisado]
```

  Un toque en "Marcar revisado" abre una nota opcional. Texto fijo: "Marcar como revisado no cambia ningún dato en el SCO ni en mitiv." Páginas de 25. El menú muestra el grupo solo si `ModoPersonal::actual()->visible()` y `personal_ver`.
- [ ] **Paso 4:** correr `DiferenciasPantallaTest`, `RendimientoTest` y después la suite completa. Esperado: todo pasa.
- [ ] **Paso 5: commit** `feat: pantalla de diferencias entre el SCO y mitiv`

### Tarea 8: prueba con la exportación real y documentación

**Archivos:** modificar `docs/entorno-demo-wsl.md`, `AGENTS.md`, `HANDOFF.md`, `scripts/demo-wsl.sh` (exportar `SIREX_PERSONAL_MODO=consulta`).

- [ ] **Paso 1:** en WSL, `vendor/bin/pint --test` y `vendor/bin/phpstan analyse`. Esperado: sin errores.
- [ ] **Paso 2:** avisar a Bruno, copiar `~/sirex-demo/admin.sqlite` a `admin.sqlite.antes-personal`, sincronizar la demo y correr `php artisan migrate` con las variables de la demo.
- [ ] **Paso 3:** importar con `--simular` y después sin él, `--servidor=103 --fecha-datos=2026-09-15`, carpeta `/mnt/c/Users/Bruno/Documents/Claude/Anita/clean_personal`. Esperado, según la medición del 2026-12-28:

| Tabla | Entran | Rechazadas |
|---|---:|---:|
| empleados | 1.044 (458 + 586) | 0 |
| novedades | 298.032 | 3.498 |
| códigos / oficinas / categorías / tipos | 508 / 78 / 15 / 49 | 0 |
| familiares | 934 | 1 |
| inasistencias | 100.306 | 27 |
| horas extras | 688 | 362 |

  Además: 28.407 novedades con `sin_empleado`, 1.231 con `codigo_desconocido`; agosto de 2026 con 646 novedades por 21.383.615,53. Si algo no da, buscar la causa antes de seguir.
- [ ] **Paso 4:** importar otra vez. Esperado: 0 altas, 0 cambios, 0 bajas. Anotar tiempo y memoria.
- [ ] **Paso 5:** comparar Diferencias con lo medido: 455 activos vinculados, 3 solo en el SCO, 119 ingresos, 24 nombres, 7 nacimientos, 5 CUIL, 393 domicilios. mitiv está vivo: una variación chica es normal si se explica.
- [ ] **Paso 6:** revisar la pantalla a 1366×768 y a 390 px, claro y oscuro.
- [ ] **Paso 7:** documentar comando, modo y permisos; poner `HANDOFF.md` al día (es del 14/10). Agregar la decisión de fuentes de datos al Vault (`Exp-Res - Decisiones.md`), con fecha.
- [ ] **Paso 8: commit** `docs: importación de Personal del SCO`

## Queda para después

Legajos, Novedades, Tablas y Reportes (etapa 2); escritura y archivo mensual (etapa 3); corte (etapa 4). Para datos oficiales falta la exportación del `.101`.
