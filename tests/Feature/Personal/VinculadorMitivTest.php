<?php

use App\Models\PersonalEmpleado;
use App\Services\Personal\VinculadorMitiv;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExportacionScoFalsa;
use Tests\Support\MitivFalso;

beforeEach(fn () => MitivFalso::crear());

function legajoSco(int $legajo, ?string $documento, array $datos = []): PersonalEmpleado
{
    return PersonalEmpleado::create($datos + ['situacion' => 'P', 'legajo' => $legajo, 'estado' => 'activo', 'nombre' => 'PEREZ ANA', 'documento' => $documento, 'huella' => str_repeat('0', 32)]);
}

test('vincula si coinciden documento y legajo, sin importar puntos ni ceros', function (string $sco, string $mitiv) {
    $id = MitivFalso::empleado(['legajo' => 984, 'numero_documento' => $mitiv]);
    $e = legajoSco(984, $sco);

    expect(app(VinculadorMitiv::class)->vincular())->toBe(['vinculados' => 1, 'sin_vinculo' => 0])
        ->and($e->fresh()->mitiv_empleado_id)->toBe($id);
})->with([['11222333', '11.222.333'], ['01222333', '1222333'], ['1222333', '01222333']]);

test('con solo el documento o solo el legajo no alcanza', function (int $legajo, ?string $documento) {
    MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11222333']);
    MitivFalso::empleado(['legajo' => 985, 'numero_documento' => null]);
    $e = legajoSco($legajo, $documento);

    expect(app(VinculadorMitiv::class)->vincular())->toBe(['vinculados' => 0, 'sin_vinculo' => 1])
        ->and($e->fresh()->mitiv_empleado_id)->toBeNull();
})->with([[983, '11222333'], [984, '99888777'], [985, null], [985, '0']]);

test('si en mitiv hay dos con el mismo documento y legajo no se elige ninguno', function () {
    MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11222333']);
    MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11.222.333']);
    legajoSco(984, '11222333');

    expect(app(VinculadorMitiv::class)->vincular()['vinculados'])->toBe(0);
});

test('el activo y el pasivo de la misma persona apuntan al mismo empleado', function () {
    $id = MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11222333']);
    legajoSco(984, '11222333');
    legajoSco(984, '11222333', ['estado' => 'pasivo']);

    app(VinculadorMitiv::class)->vincular();

    expect(PersonalEmpleado::pluck('mitiv_empleado_id')->all())->toBe([$id, $id]);
});

test('un vínculo que dejó de coincidir se quita', function () {
    MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11222333']);
    $e = legajoSco(984, '99888777', ['mitiv_empleado_id' => 1]);

    app(VinculadorMitiv::class)->vincular();

    expect($e->fresh()->mitiv_empleado_id)->toBeNull();
});

test('el comando vincula después de importar, pero no al simular', function () {
    $id = MitivFalso::empleado(['legajo' => 984, 'numero_documento' => '11222333']);
    $opciones = ['carpeta' => ExportacionScoFalsa::crear(['demp' => [['SIT' => 'P', 'NLEG' => '984', 'NRODOC' => '11222333']]]), '--fecha-datos' => '2026-12-22', '--servidor' => '101'];

    $this->artisan('personal:importar', $opciones)->expectsOutputToContain('Vinculados con mitiv: 1')->assertSuccessful();
    expect(PersonalEmpleado::value('mitiv_empleado_id'))->toBe($id);

    PersonalEmpleado::query()->update(['mitiv_empleado_id' => null]);
    $this->artisan('personal:importar', $opciones + ['--simular' => true])->assertSuccessful();
    expect(PersonalEmpleado::value('mitiv_empleado_id'))->toBeNull();
});

test('si mitiv no responde la importación termina y los vínculos quedan como estaban', function () {
    $opciones = ['carpeta' => ExportacionScoFalsa::crear(['demp' => [['SIT' => 'P', 'NLEG' => '984', 'NRODOC' => '11222333']]]), '--fecha-datos' => '2026-12-22', '--servidor' => '101'];
    $this->artisan('personal:importar', $opciones);
    PersonalEmpleado::query()->update(['mitiv_empleado_id' => 77]);
    Schema::connection('pgsql_mitiv')->drop('empleados');

    expect(Artisan::call('personal:importar', $opciones))->toBe(0)
        ->and(Artisan::output())->toContain('No se pudo vincular con mitiv: los vínculos quedan como estaban')
        ->and(PersonalEmpleado::value('mitiv_empleado_id'))->toBe(77);
});
