<?php

use App\Livewire\Personal\Diferencias;
use App\Models\Permiso;
use App\Models\PersonalEmpleado;
use App\Models\PersonalImportacion;
use App\Models\PersonalRevision;
use App\Models\User;
use App\Services\Personal\MenuPersonal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

function usuarioCon(string ...$permisos): User
{
    $user = User::factory()->create();
    foreach ($permisos as $permiso) {
        Permiso::create(['user_id' => $user->id, 'nombre' => $permiso]);
    }

    return $user;
}

/** Legajo activo vinculado, con otra fecha de ingreso que en mitiv. */
function legajoConDiferencia(int $legajo, string $nombre): PersonalEmpleado
{
    $id = MitivFalso::empleado(['legajo' => $legajo, 'apellido' => $nombre, 'nombre' => '', 'fecha_ingreso' => '2004-03-15']);

    return PersonalEmpleado::create(['situacion' => 'P', 'legajo' => $legajo, 'estado' => 'activo', 'nombre' => $nombre, 'documento' => "$legajo",
        'fecha_ingreso' => '2001-05-02', 'mitiv_empleado_id' => $id, 'huella' => str_repeat('0', 32)]);
}

/** Huella de los valores que la pantalla muestra ahora para esa diferencia. */
function huellaDe(string $clave): string
{
    return app(App\Services\Personal\Diferencias::class)->todas()->firstWhere('clave', $clave)->huella();
}

beforeEach(function () {
    MitivFalso::crear();
    config(['sirex.personal_modo' => 'consulta']);
    legajoConDiferencia(984, 'GOMEZ');
    legajoConDiferencia(985, 'DIAZ');
});

test('con el módulo apagado la pantalla no existe y el menú no aparece', function () {
    config(['sirex.personal_modo' => 'apagado']);
    $user = usuarioCon('personal_ver', 'personal_editar');

    $this->actingAs($user)->get('/personal/diferencias')->assertNotFound();
    expect(MenuPersonal::para($user))->toBe([]);
    $this->get('/oficinas')->assertOk()->assertDontSee('Personal (haberes)');
});

test('hace falta personal_ver: rrhh_ver no alcanza', function () {
    $rrhh = usuarioCon('rrhh_ver', 'rrhh_sensibles');
    $this->actingAs($rrhh)->get('/personal/diferencias')->assertForbidden();
    expect(MenuPersonal::para($rrhh))->toBe([]);

    $this->actingAs(usuarioCon('personal_ver'))->get('/personal/diferencias')->assertOk()
        ->assertSee('Personal (haberes)')->assertSee('GOMEZ')->assertSee('02/05/2001')->assertSee('15/03/2004')
        ->assertDontSee('Marcar revisado');
});

test('sin iniciar sesión no se entra', function () {
    $this->get('/personal/diferencias')->assertRedirect(route('login'));
});

test('muestra de cuándo son los datos', function () {
    $user = usuarioCon('personal_ver');
    Livewire::actingAs($user)->test(Diferencias::class)->assertSee('Todavía no se importaron datos del SCO');

    PersonalImportacion::create(['servidor' => '101', 'fecha_datos' => '2026-12-22', 'resultado' => [], 'avisos' => []]);
    Livewire::actingAs($user)->test(Diferencias::class)->assertSee('Datos del SCO al 22/12/2026 (101)');
});

test('revisar y deshacer exigen personal_editar aunque se llamen directo', function (string $accion) {
    Livewire::actingAs(usuarioCon('personal_ver'))->test(Diferencias::class)
        ->call($accion, 'P-984-activo:ingreso', 'x')->assertForbidden();
    expect(PersonalRevision::count())->toBe(0);
})->with(['revisar', 'deshacer']);

test('si apagan el módulo o quitan el permiso con la pantalla abierta, no se puede seguir', function () {
    $user = usuarioCon('personal_ver', 'personal_editar');
    $pantalla = Livewire::actingAs($user)->test(Diferencias::class);
    config(['sirex.personal_modo' => 'apagado']);

    $pantalla->call('revisar', 'P-984-activo:ingreso', huellaDe('P-984-activo:ingreso'))->assertNotFound();
    expect(PersonalRevision::count())->toBe(0);
});

test('marcar revisado con nota la saca de pendientes y se puede deshacer', function () {
    $user = usuarioCon('personal_ver', 'personal_editar');
    $pantalla = Livewire::actingAs($user)->test(Diferencias::class)
        ->assertSee('Marcar revisado')
        ->call('abrirNota', 'P-984-activo:ingreso')
        ->set('nota', 'Vale la del SCO')
        ->call('revisar', 'P-984-activo:ingreso', huellaDe('P-984-activo:ingreso'))
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success')
        ->assertDontSee('GOMEZ')->assertSee('DIAZ')
        ->assertSet('nota', '')
        ->set('estado', 'revisadas')
        ->assertSee('GOMEZ')->assertSee('Vale la del SCO')->assertSee($user->name)->assertDontSee('DIAZ');

    $pantalla->call('deshacer', 'P-984-activo:ingreso')->assertDontSee('GOMEZ');
    expect(PersonalRevision::count())->toBe(0);
});

test('la nota tiene un máximo de 255 caracteres', function () {
    Livewire::actingAs(usuarioCon('personal_ver', 'personal_editar'))->test(Diferencias::class)
        ->call('abrirNota', 'P-984-activo:ingreso')
        ->set('nota', str_repeat('a', 256))
        ->call('revisar', 'P-984-activo:ingreso', huellaDe('P-984-activo:ingreso'))
        ->assertHasErrors('nota');
    expect(PersonalRevision::count())->toBe(0);
});

test('si la diferencia ya no existe al revisarla, avisa', function () {
    $pantalla = Livewire::actingAs(usuarioCon('personal_ver', 'personal_editar'))->test(Diferencias::class);
    $huella = huellaDe('P-984-activo:ingreso');
    PersonalEmpleado::where('legajo', 984)->update(['fecha_ingreso' => '2004-03-15']);

    $pantalla->call('revisar', 'P-984-activo:ingreso', $huella)->assertOk()->assertDispatched('toast', type: 'error');
});

test('no marca como revisado un valor que la persona no vio', function () {
    $pantalla = Livewire::actingAs(usuarioCon('personal_ver', 'personal_editar'))->test(Diferencias::class);
    $vista = huellaDe('P-984-activo:ingreso');
    PersonalEmpleado::where('legajo', 984)->update(['fecha_ingreso' => '1999-09-09']);

    $pantalla->call('revisar', 'P-984-activo:ingreso', $vista)->assertDispatched('toast', type: 'error')->assertSee('09/09/1999');
    expect(PersonalRevision::count())->toBe(0);
});

test('si falla al guardar la revisión, el log no lleva datos personales', function () {
    $huella = huellaDe('P-984-activo:ingreso');
    Schema::connection('mysql_admin')->table('personal_revisiones', fn ($t) => $t->dropColumn('nota'));
    Exceptions::fake();

    Livewire::actingAs(usuarioCon('personal_ver', 'personal_editar'))->test(Diferencias::class)
        ->set('nota', 'nota privada')->call('revisar', 'P-984-activo:ingreso', $huella)->assertDispatched('toast', type: 'error');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getPrevious() === null && ! str_contains($e->getMessage(), 'nota privada') && ! str_contains($e->getMessage(), '02/05/2001'));
});

test('busca por nombre o legajo, y filtrar vuelve a la primera página', function () {
    foreach (range(1, 30) as $n) {
        legajoConDiferencia($n, "APELLIDO$n");
    }
    $pantalla = Livewire::actingAs(usuarioCon('personal_ver'))->test(Diferencias::class)->call('gotoPage', 2);
    expect($pantalla->get('paginators.page'))->toBe(2);

    foreach ([['texto', '984'], ['texto', 'díaz'], ['campo', 'estado'], ['estado', 'revisadas']] as [$propiedad, $valor]) {
        $pantalla->call('gotoPage', 2)->set($propiedad, $valor);
        expect($pantalla->get('paginators.page'))->toBe(1);
    }

    Livewire::actingAs(usuarioCon('personal_ver'))->test(Diferencias::class)
        ->set('texto', '984')->assertSee('GOMEZ')->assertDontSee('DIAZ')
        ->set('texto', 'díaz')->assertSee('DIAZ')->assertDontSee('GOMEZ');
});

test('un campo o estado desconocido en la URL usa los de siempre', function () {
    Livewire::withQueryParams(['campo' => 'password', 'estado' => 'x'])->actingAs(usuarioCon('personal_ver'))
        ->test(Diferencias::class)->assertSet('campo', 'ingreso')->assertSet('estado', 'pendientes')->assertSee('GOMEZ');
});

test('si mitiv no responde la pantalla avisa y no se rompe', function () {
    $huella = huellaDe('P-984-activo:ingreso');
    Schema::connection('pgsql_mitiv')->drop('empleados');

    $this->actingAs(usuarioCon('personal_ver'))->get('/personal/diferencias')->assertOk()
        ->assertSee('No se pudieron consultar los datos');
    Livewire::actingAs(usuarioCon('personal_ver', 'personal_editar'))->test(Diferencias::class)
        ->call('revisar', 'P-984-activo:ingreso', $huella)->assertDispatched('toast', type: 'error');
});

test('la pantalla consulta mitiv una vez por tabla', function () {
    $this->actingAs(usuarioCon('personal_ver'));
    DB::connection('pgsql_mitiv')->enableQueryLog();

    $this->get('/personal/diferencias')->assertOk();

    expect(DB::connection('pgsql_mitiv')->getQueryLog())->toHaveCount(2);
});
