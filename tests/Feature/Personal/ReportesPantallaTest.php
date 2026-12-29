<?php

use App\Livewire\Personal\Reportes;
use App\Models\PersonalAcceso;
use App\Models\PersonalImportacion;
use Livewire\Livewire;
use Tests\Support\PersonalFalso;

beforeEach(function () {
    config(['sirex.personal_modo' => 'consulta']);
    PersonalImportacion::create(['servidor' => '101', 'fecha_datos' => '2026-12-22', 'resultado' => [], 'avisos' => []]);
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::empleado(['nombre' => '=HYPERLINK("x")', 'sexo' => 'F']);
    PersonalFalso::empleado(['legajo' => 985, 'nombre' => 'DIAZ LUIS', 'sexo' => 'M']);
});

test('la hoja aplica filtros, columnas y agrupación, y dice de cuándo son los datos', function () {
    $this->actingAs(PersonalFalso::usuario('personal_ver'))
        ->get('/personal/reportes/personal-general?sexo=M&columnas=legajo,nombre&agrupar=situacion')->assertOk()
        ->assertSee('Listado de personal')->assertSee('DIAZ LUIS')->assertDontSee('HYPERLINK')
        ->assertSee('Permanente')->assertSee('Sexo: Masculino')->assertDontSee('Función')
        ->assertSee('Datos del SCO al 22/12/2026')->assertSee('1 registro');
});

test('un reporte que no existe da 404 y un filtro inválido, 422', function () {
    $this->actingAs(PersonalFalso::usuario('personal_ver'));
    $this->get('/personal/reportes/nada')->assertNotFound();
    $this->get('/personal/reportes/personal-general?situacion=ZZ')->assertStatus(422);
    $this->get('/personal/reportes/novedades')->assertStatus(422);
    $this->get('/personal/reportes/personal-general?columnas[]=x&orden[]=x&agrupar[]=x&sexo[]=M')->assertOk();
});

test('el CSV pide exportar_listados, no ejecuta fórmulas y deja los negativos como número', function () {
    PersonalFalso::novedad(['monto' => -1390.6]);
    $url = '/personal/reportes/novedades?anio=2026&columnas=nombre,monto&agrupar=codigo&formato=csv';

    $this->actingAs(PersonalFalso::usuario('personal_ver'))->get($url)->assertForbidden();
    $csv = $this->actingAs(PersonalFalso::usuario('personal_ver', 'exportar_listados'))->get($url)->assertOk()->streamedContent();

    expect($csv)->toBe("\xEF\xBB\xBF".'Grupo;"Apellido y nombre";Monto'."\n".'"Código 160 - SEGURO";"\'=HYPERLINK(""x"")";-1390,60'."\n");
});

test('la pantalla lista los reportes y arma el enlace con lo elegido', function () {
    $pantalla = Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Reportes::class)
        ->assertSee('Listado de personal')->assertSee('Escalafón')->assertSee('Retenciones y asignaciones')
        ->call('elegir', 'personal-general')->assertSee('Categoría desde')->assertDontSee('Excel (CSV)')
        ->set('filtros.sexo', 'M')->set('agrupar', 'oficina')->set('columnas', ['nombre', 'legajo']);

    expect($pantalla->viewData('url'))->toBe(route('personal.reportes.ver', ['reporte' => 'personal-general', 'sexo' => 'M', 'orden' => 'nombre', 'agrupar' => 'oficina', 'columnas' => 'legajo,nombre']));

    $pantalla->set('filtros.cat_desde', 'abc')->assertSee('no es válido')->assertViewHas('url', null)
        ->call('elegir', 'inventado')->assertSet('clave', '');
});

test('novedades arranca en el último mes con datos y sin año ni legajo no deja abrir', function () {
    PersonalFalso::novedad();
    Livewire::actingAs(PersonalFalso::usuario('personal_ver', 'exportar_listados'))->test(Reportes::class)->call('elegir', 'novedades')
        ->assertSet('filtros.anio', '2026')->assertSet('filtros.mes', '11')->assertSee('Excel (CSV)')
        ->set('filtros.anio', '')->assertSee('Indicá el año o el legajo')->assertViewHas('url', null);
});

test('una barra antes de una comilla no rompe las celdas del CSV', function () {
    PersonalFalso::empleado(['legajo' => 986, 'nombre' => 'RUIZ\\";=1+1', 'sexo' => 'M']);
    $csv = $this->actingAs(PersonalFalso::usuario('personal_ver', 'exportar_listados'))
        ->get('/personal/reportes/personal-general?sexo=M&orden=legajo&columnas=legajo,nombre&formato=csv')->assertOk()->streamedContent();

    expect($csv)->toContain('986;"RUIZ\\"";=1+1"'."\n");
});

test('el historial de un legajo queda registrado como la ficha; un listado general, no', function () {
    PersonalFalso::novedad(['legajo' => 985]);
    PersonalFalso::novedad(['legajo' => 985, 'situacion' => 'T']);
    PersonalFalso::novedad();
    $usuario = PersonalFalso::usuario('personal_ver');
    $this->actingAs($usuario)->get('/personal/reportes/novedades?anio=2026')->assertOk();
    expect(PersonalAcceso::count())->toBe(0);

    $this->get('/personal/reportes/novedades?legajo=985')->assertOk();
    expect(PersonalAcceso::orderBy('situacion')->get(['user_id', 'situacion', 'legajo'])->toArray())->toBe([
        ['user_id' => $usuario->id, 'situacion' => 'P', 'legajo' => 985],
        ['user_id' => $usuario->id, 'situacion' => 'T', 'legajo' => 985],
    ]);
});

test('ver los familiares de un legajo también queda registrado, aunque no tenga novedades', function () {
    PersonalFalso::familiar(['legajo' => 985]);
    $this->actingAs(PersonalFalso::usuario('personal_ver'))->get('/personal/reportes/familiares?legajo=985')->assertOk();

    expect(PersonalAcceso::get(['situacion', 'legajo'])->toArray())->toBe([['situacion' => 'P', 'legajo' => 985]]);
});
