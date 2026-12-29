<?php

use App\Exceptions\ImportacionDetenida;
use App\Models\PersonalEmpleado;
use App\Models\PersonalImportacion;
use App\Models\PersonalNovedad;
use App\Models\PersonalRechazo;
use App\Services\Personal\Sco\ImportadorSco;
use App\Services\Personal\Sco\LectorSco;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExportacionScoFalsa;

function legajosSco(int $cantidad, array $cambios = []): array
{
    return array_map(fn (int $n) => ($cambios[$n] ?? []) + [
        'SIT' => 'P', 'NLEG' => (string) $n, 'APYNOM' => "APELLIDO$n NOMBRE", 'NRODOC' => (string) (20000000 + $n), 'DOM' => "CALLE $n", 'FECING' => '01/02/2001',
    ], range(1, $cantidad));
}

function novedadesSco(int $cantidad): array
{
    return array_map(fn (int $n) => ['SIT' => 'P', 'NLEG' => (string) $n, 'ANO' => '2026', 'MES' => '8', 'CODIGO' => '113', 'MONTO' => '10.5'], range(1, $cantidad));
}

function importarSco(array $tablas, bool $simular = false): array
{
    return app(ImportadorSco::class)->importar(new LectorSco(ExportacionScoFalsa::crear($tablas)), CarbonImmutable::parse('2026-12-22'), '101', $simular);
}

function fotoPersonal(): array
{
    return array_map(fn (string $tabla) => DB::connection('mysql_admin')->table($tabla)->orderBy('id')->get()->all(),
        ['personal_empleados', 'personal_novedades', 'personal_codigos', 'personal_horas_extras', 'personal_rechazos', 'personal_importaciones']);
}

test('la primera importación da de alta todo y queda registrada', function () {
    $r = importarSco([
        'demp' => legajosSco(2),
        'noreas' => novedadesSco(3),
        'retasi' => [['CODIGO' => '113', 'DESCRI' => 'CUOTA']],
    ]);

    expect($r['personal_empleados'])->toBe(['altas' => 2, 'cambios' => 0, 'bajas' => 0, 'iguales' => 0, 'rechazadas' => 0, 'avisos' => 0])
        ->and($r['personal_novedades']['altas'])->toBe(3)
        ->and(PersonalNovedad::orderBy('legajo')->pluck('sin_empleado')->all())->toBe([false, false, true])
        ->and(PersonalNovedad::where('codigo_desconocido', true)->count())->toBe(0)
        ->and(PersonalEmpleado::where('legajo', 1)->first()->fecha_ingreso->toDateString())->toBe('2001-02-01');

    $ultima = PersonalImportacion::ultima();
    expect(PersonalImportacion::count())->toBe(1)
        ->and($ultima->servidor)->toBe('101')
        ->and($ultima->fecha_datos->toDateString())->toBe('2026-12-22')
        ->and($ultima->resultado['personal_novedades']['altas'])->toBe(3);
});

test('importar otra vez lo mismo no cambia nada', function () {
    $tablas = ['demp' => legajosSco(3), 'noreas' => novedadesSco(3), 'ausen' => [['SIT' => 'P', 'NLEG' => '1', 'DIA' => '3', 'MES' => '2', 'ANO' => '2010', 'CODINA' => '19']]];
    importarSco($tablas);
    $ids = PersonalEmpleado::orderBy('legajo')->pluck('id')->all();

    $r = importarSco($tablas);

    foreach ($r as $tabla => $cantidades) {
        expect([$cantidades['altas'], $cantidades['cambios'], $cantidades['bajas']])->toBe([0, 0, 0], $tabla);
    }
    expect($r['personal_inasistencias']['iguales'])->toBe(1)
        ->and(PersonalEmpleado::orderBy('legajo')->pluck('id')->all())->toBe($ids)
        ->and(PersonalImportacion::count())->toBe(2);
});

test('aplica cambios, altas y bajas sin perder el id ni el vínculo con mitiv', function () {
    importarSco(['demp' => legajosSco(30)]);
    $id = PersonalEmpleado::where('legajo', 7)->value('id');
    PersonalEmpleado::where('legajo', 7)->update(['mitiv_empleado_id' => 55]);

    $legajos = legajosSco(31, [7 => ['DOM' => 'OTRA CALLE']]);
    unset($legajos[29]); // legajo 30
    $r = importarSco(['demp' => array_values($legajos)]);

    expect($r['personal_empleados'])->toMatchArray(['altas' => 1, 'cambios' => 1, 'bajas' => 1, 'iguales' => 28])
        ->and(PersonalEmpleado::find($id)->only(['legajo', 'domicilio', 'mitiv_empleado_id']))->toBe(['legajo' => 7, 'domicilio' => 'OTRA CALLE', 'mitiv_empleado_id' => 55])
        ->and(PersonalEmpleado::where('legajo', 30)->exists())->toBeFalse();
});

test('la misma clave en activos y pasivos, o el legajo en otra situación, son registros separados', function () {
    importarSco([
        'demp' => [['SIT' => 'P', 'NLEG' => '984', 'APYNOM' => 'UNO']],
        'empbaj' => [['SIT' => 'P', 'NLEG' => '984', 'APYNOM' => 'UNO'], ['SIT' => 'S', 'NLEG' => '984', 'APYNOM' => 'OTRO']],
    ]);

    expect(PersonalEmpleado::orderBy('id')->get()->map(fn ($e) => "{$e->situacion}-{$e->legajo}-{$e->estado}")->all())
        ->toBe(['P-984-activo', 'P-984-pasivo', 'S-984-pasivo']);
});

test('simular informa lo mismo y no graba', function () {
    importarSco(['demp' => legajosSco(3)]);
    $antes = fotoPersonal();
    $tablas = ['demp' => legajosSco(4, [2 => ['DOM' => 'OTRA']]), 'noreas' => [['SIT' => 'P', 'NLEG' => '1', 'ANO' => '7201', 'MES' => '1', 'CODIGO' => '5']]];

    $simulado = importarSco($tablas, simular: true);

    expect(fotoPersonal())->toEqual($antes)
        ->and($simulado['personal_empleados'])->toMatchArray(['altas' => 1, 'cambios' => 1])
        ->and($simulado['personal_novedades']['rechazadas'])->toBe(1)
        ->and(importarSco($tablas))->toBe($simulado);
});

test('si una tabla pierde muchas filas se detiene sin tocar nada', function (int $quedan) {
    importarSco(['demp' => legajosSco(100), 'noreas' => novedadesSco(5)]);
    $antes = fotoPersonal();

    expect(fn () => importarSco(['demp' => legajosSco($quedan), 'noreas' => novedadesSco(6)]))
        ->toThrow(ImportacionDetenida::class, 'personal_empleados');
    expect(fotoPersonal())->toEqual($antes);
})->with([0, 94]);

test('activos y pasivos se controlan por separado: un demp cortado no se tapa con los pasivos', function () {
    $pasivos = array_map(fn (array $f) => ['SIT' => 'O'] + $f, legajosSco(200));
    importarSco(['demp' => legajosSco(100), 'empbaj' => $pasivos]);

    expect(fn () => importarSco(['demp' => legajosSco(88), 'empbaj' => $pasivos]))->toThrow(ImportacionDetenida::class, 'activo');
    expect(PersonalEmpleado::where('estado', 'activo')->count())->toBe(100);
});

test('una baja chica no detiene la importación', function (int $habia, int $quedan) {
    importarSco(['demp' => legajosSco($habia)]);

    expect(importarSco(['demp' => legajosSco($quedan)])['personal_empleados']['bajas'])->toBe($habia - $quedan);
})->with([[100, 95], [15, 14]]);

test('una tabla chica que queda vacía detiene la importación', function () {
    importarSco(['demp' => legajosSco(2)]);

    expect(fn () => importarSco([]))->toThrow(ImportacionDetenida::class);
});

test('si falla al grabar la última tabla queda todo como estaba', function () {
    importarSco(['demp' => legajosSco(3), 'noreas' => [['SIT' => '', 'NLEG' => '1']]]);
    $antes = fotoPersonal();
    DB::connection('mysql_admin')->beforeExecuting(function (string $sql) {
        if (str_starts_with($sql, 'insert into "personal_horas_extras"')) {
            throw new RuntimeException('corte de luz');
        }
    });

    expect(fn () => importarSco(['demp' => legajosSco(9), 'hsex' => [['SIT' => 'P', 'NLEG' => '1', 'FECHA' => '01/02/1999']]]))
        ->toThrow(RuntimeException::class, 'corte de luz');
    expect(fotoPersonal())->toEqual($antes);
});

test('los rechazos guardan la fila y el motivo, y se reemplazan en cada corrida', function () {
    importarSco(['demp' => [
        ['SIT' => 'P', 'NLEG' => '1', 'APYNOM' => 'PRIMERO'],
        ['SIT' => 'P', 'NLEG' => '1', 'APYNOM' => 'SEGUNDO'],
        ['SIT' => 'P', 'NLEG' => '2', 'FECNAC' => '26/04/279'],
        ['SIT' => '', 'NLEG' => '3', 'FECNAC' => '26/04/279'],
    ]]);

    expect(PersonalRechazo::orderBy('linea')->get()->map(fn ($r) => [$r->tabla, $r->linea, $r->motivo, $r->gravedad])->all())->toBe([
        ['demp', 2, 'Clave repetida', 'rechazada'],
        ['demp', 3, 'Fecha rota en FECNAC', 'aviso'],
        ['demp', 4, 'Sin situación o legajo', 'rechazada'],
    ])
        ->and(PersonalRechazo::where('linea', 2)->value('fila'))->toContain('SEGUNDO')
        ->and(PersonalEmpleado::where('legajo', 1)->value('nombre'))->toBe('PRIMERO')
        ->and(PersonalImportacion::ultima()->avisos)->toBe(['demp' => ['Clave repetida' => 1, 'Fecha rota en FECNAC' => 1, 'Sin situación o legajo' => 1]]);

    importarSco(['demp' => legajosSco(2)]);
    expect(PersonalRechazo::count())->toBe(0);
});

test('una fila con otra cantidad de columnas se rechaza y las demás entran bien', function () {
    $carpeta = ExportacionScoFalsa::crear(['codigo' => [['CODINA' => '19', 'DESC' => 'ENFERMEDAD']]]);
    file_put_contents($carpeta.'/codigo.tsv', "9\t20\n", FILE_APPEND);

    $r = app(ImportadorSco::class)->importar(new LectorSco($carpeta), CarbonImmutable::parse('2026-12-22'), '101');

    expect($r['personal_tipos_inasistencia'])->toMatchArray(['altas' => 1, 'rechazadas' => 1])
        ->and(PersonalRechazo::value('motivo'))->toBe('Cantidad de columnas distinta');
});

// --- Comando ---

test('el comando importa y muestra cantidades sin datos de personas', function () {
    $carpeta = ExportacionScoFalsa::crear(['demp' => [...legajosSco(2), ['SIT' => '', 'NLEG' => '9', 'APYNOM' => 'RECHAZADO', 'NRODOC' => '33444555']]]);

    expect(Artisan::call('personal:importar', ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101']))->toBe(0);

    expect(Artisan::output())->toContain('personal_empleados', 'Sin situación o legajo')
        ->not->toContain('APELLIDO1')->not->toContain('20000001')->not->toContain('RECHAZADO')->not->toContain('33444555')
        ->and(PersonalEmpleado::count())->toBe(2);
});

test('el comando con --simular no graba', function () {
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);

    $this->artisan('personal:importar', ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101', '--simular' => true])
        ->expectsOutputToContain('Simulación')->assertSuccessful();
    expect(PersonalEmpleado::count())->toBe(0)->and(PersonalImportacion::count())->toBe(0);
});

test('el comando exige fecha y servidor válidos', function (array $opciones) {
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);

    $this->artisan('personal:importar', ['carpeta' => $carpeta] + $opciones)->assertFailed();
    expect(PersonalImportacion::count())->toBe(0);
})->with([
    'sin fecha' => [['--servidor' => '101']],
    'fecha imposible' => [['--servidor' => '101', '--fecha-datos' => '2026-02-31']],
    'fecha futura' => [['--servidor' => '101', '--fecha-datos' => '2999-01-01']],
    'sin servidor' => [['--fecha-datos' => '2026-12-22']],
    'servidor en blanco' => [['--fecha-datos' => '2026-12-22', '--servidor' => ' ']],
]);

test('una exportación más vieja que la última no pisa los datos', function () {
    PersonalImportacion::create(['servidor' => '101', 'fecha_datos' => '2026-12-22', 'resultado' => [], 'avisos' => []]);
    $opciones = ['carpeta' => ExportacionScoFalsa::crear(['demp' => legajosSco(2)]), '--servidor' => '101'];

    $this->artisan('personal:importar', $opciones + ['--fecha-datos' => '2026-12-21'])->expectsOutputToContain('22/12/2026')->assertFailed();
    expect(PersonalEmpleado::count())->toBe(0);
    $this->artisan('personal:importar', $opciones + ['--fecha-datos' => '2026-12-22'])->assertSuccessful();
});

test('avisa si una tabla quedó vacía en la primera importación', function () {
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);

    Artisan::call('personal:importar', ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101']);

    expect(Artisan::output())->toMatch('/Tablas sin ninguna fila:.*personal_novedades/')->not->toMatch('/sin ninguna fila:.*personal_empleados/');
});

test('en modo carga no se importa: pisaría lo cargado en SiRex', function () {
    config(['sirex.personal_modo' => 'carga']);
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);

    $this->artisan('personal:importar', ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101'])->assertFailed();
    expect(PersonalEmpleado::count())->toBe(0);
});

test('no corren dos importaciones a la vez', function () {
    Cache::lock('personal.importar', 60)->get();
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);

    $this->artisan('personal:importar', ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101'])
        ->expectsOutputToContain('Ya hay una importación en curso')->assertFailed();
    expect(PersonalEmpleado::count())->toBe(0);
});

test('si falta un archivo o la base falla, el comando lo dice sin mostrar datos y suelta el candado', function () {
    $carpeta = ExportacionScoFalsa::crear(['demp' => legajosSco(2)]);
    unlink($carpeta.'/hsex.tsv');
    $opciones = ['carpeta' => $carpeta, '--fecha-datos' => '2026-12-22', '--servidor' => '101'];
    $this->artisan('personal:importar', $opciones)->expectsOutputToContain('hsex.tsv')->assertFailed();

    touch($carpeta.'/hsex.tsv');
    DB::connection('mysql_admin')->statement('drop index personal_empleados_situacion_legajo_estado_unique');
    DB::connection('mysql_admin')->statement('create unique index prueba on personal_empleados (fecha_ingreso)');
    expect(Artisan::call('personal:importar', $opciones))->toBe(1)
        ->and(Artisan::output())->toContain('No se grabó nada')->not->toContain('APELLIDO1')
        ->and(Cache::lock('personal.importar', 60)->get())->toBeTrue();
});
