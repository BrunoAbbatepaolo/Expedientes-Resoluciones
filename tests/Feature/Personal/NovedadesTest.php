<?php

use App\Livewire\Personal\Novedades;
use App\Models\PersonalImportacion;
use Livewire\Livewire;
use Tests\Support\PersonalFalso;

beforeEach(function () {
    config(['sirex.personal_modo' => 'consulta']);
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::codigo(302, 'A', 'HIJO');
    PersonalFalso::empleado();
});

test('abre en el último mes con datos que no pase la fecha de la exportación', function () {
    PersonalImportacion::create(['servidor' => '101', 'fecha_datos' => '2026-12-22', 'resultado' => [], 'avisos' => []]);
    PersonalFalso::novedad(['anio' => 2055, 'mes' => 3]);
    PersonalFalso::novedad(['anio' => 2027, 'mes' => 1]);
    PersonalFalso::novedad(['anio' => 2025, 'mes' => 12]);
    PersonalFalso::novedad(['anio' => 2026, 'mes' => 9]);

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Novedades::class)->assertSet('anio', '2026')->assertSet('mes', '9');
});

test('totaliza por separado retenciones, asignaciones y códigos que no están en la tabla', function () {
    PersonalFalso::empleado(['estado' => 'pasivo', 'nombre' => 'NOMBRE VIEJO']); // no debe duplicar
    PersonalFalso::novedad(['monto' => 100.10]);
    PersonalFalso::novedad(['situacion' => 'S', 'monto' => 50.20]);
    PersonalFalso::novedad(['codigo' => 302, 'monto' => 7]);
    PersonalFalso::novedad(['codigo' => 999, 'monto' => 3]);
    PersonalFalso::novedad(['mes' => 10, 'monto' => 1000]);

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Novedades::class)
        ->assertViewHas('totales', ['R' => [2, 150.30], 'A' => [1, 7.0], '' => [1, 3.0]])
        ->assertSee('GOMEZ ANA')->assertDontSee('NOMBRE VIEJO')->assertSee('SEGURO')->assertSee('150,30')->assertDontSee('1.000,00');
});

test('filtra por tipo, situación, código y persona', function () {
    PersonalFalso::empleado(['legajo' => 985, 'nombre' => 'DIAZ LUIS']);
    PersonalFalso::novedad(['monto' => 11.11]);
    PersonalFalso::novedad(['legajo' => 985, 'monto' => 22.22]);
    PersonalFalso::novedad(['codigo' => 302, 'monto' => 33.33]);
    PersonalFalso::novedad(['situacion' => 'S', 'monto' => 44.44]);
    $pantalla = Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Novedades::class);

    foreach ([['tipo', 'A', '33,33'], ['situacion', 'S', '44,44'], ['codigo', '302', '33,33'], ['texto', '985', '22,22'], ['texto', 'díaz', '22,22']] as [$filtro, $valor, $ve]) {
        $pantalla->call('limpiar')->set($filtro, $valor)->assertSee($ve);
        foreach (array_diff(['11,11', '22,22', '33,33', '44,44'], [$ve]) as $otro) {
            $pantalla->assertDontSee($otro);
        }
    }
});

test('el mes anterior y el siguiente cambian de año, y un período inválido no rompe', function () {
    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Novedades::class)
        ->set('anio', '2026')->set('mes', '1')->call('mover', -1)->assertSet('anio', '2025')->assertSet('mes', '12')
        ->call('mover', 1)->assertSet('anio', '2026')->assertSet('mes', '1')
        ->set('anio', 'abc')->assertOk()->set('mes', '99')->assertOk()->call('mover', 1)->assertOk();
});
