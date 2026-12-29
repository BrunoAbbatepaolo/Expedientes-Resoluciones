<?php

use App\Livewire\Personal\FichaLegajo;
use App\Livewire\Personal\Legajos;
use App\Livewire\Rrhh\FichaEmpleado;
use App\Models\PersonalAcceso;
use App\Models\PersonalOficina;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\MitivFalso;
use Tests\Support\PersonalFalso;

beforeEach(fn () => config(['sirex.personal_modo' => 'consulta']));

test('las pantallas de consulta exigen el módulo prendido y personal_ver', function (string $ruta) {
    $id = PersonalFalso::empleado()->id;
    $ruta = str_replace('{id}', (string) $id, $ruta);

    $this->get($ruta)->assertRedirect(route('login'));
    $this->actingAs(PersonalFalso::usuario('rrhh_ver', 'rrhh_sensibles', 'admin_ver'))->get($ruta)->assertForbidden();
    $this->actingAs(PersonalFalso::usuario('personal_ver'))->get($ruta)->assertOk();
    config(['sirex.personal_modo' => 'apagado']);
    $this->get($ruta)->assertNotFound();
})->with(['/personal/legajos', '/personal/legajos/{id}', '/personal/novedades', '/personal/tablas', '/personal/reportes', '/personal/reportes/personal-general']);

test('busca activos por nombre, legajo, documento o CUIL', function (string $texto, array $ve) {
    PersonalFalso::empleado(['legajo' => 984, 'nombre' => 'PEÑA GOMEZ, ANA', 'documento' => '11222333', 'cuil' => '27112223334']);
    PersonalFalso::empleado(['legajo' => 985, 'nombre' => 'DIAZ LUIS', 'documento' => '22333444', 'cuil' => '20223334445']);

    $pantalla = Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Legajos::class)->set('texto', $texto);
    foreach (['PEÑA', 'DIAZ'] as $nombre) {
        in_array($nombre, $ve, true) ? $pantalla->assertSee($nombre) : $pantalla->assertDontSee($nombre);
    }
})->with([
    ['', ['PEÑA', 'DIAZ']], ['peña', ['PEÑA']], ['ana gomez', ['PEÑA']], ['Díaz', ['DIAZ']], ['984', ['PEÑA']],
    ['22333444', ['DIAZ']], ['27-11222333-4', ['PEÑA']], ['%', []], ['zzz', []],
]);

test('filtra por estado, situación y oficina', function () {
    PersonalFalso::fila(PersonalOficina::class, ['codigo' => 72, 'subcodigo' => 0, 'nombre' => 'COMPUTOS']);
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'UNO', 'oficina' => 72]);
    PersonalFalso::empleado(['legajo' => 1, 'situacion' => 'S', 'nombre' => 'DOS']);
    PersonalFalso::empleado(['legajo' => 3, 'nombre' => 'TRES', 'estado' => 'pasivo']);

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Legajos::class)
        ->assertSee('UNO')->assertSee('COMPUTOS')->assertSee('DOS')->assertDontSee('TRES')
        ->set('situacion', 'S')->assertDontSee('UNO')->assertSee('DOS')
        ->call('limpiar')->set('oficina', '72')->assertSee('UNO')->assertDontSee('DOS')
        ->call('limpiar')->set('estado', 'pasivo')->assertSee('TRES')->assertDontSee('DOS')
        ->set('estado', 'todos')->assertSee('UNO')->assertSee('TRES')
        ->set('estado', 'inventado')->assertSet('estado', 'activo');
});

test('la ficha muestra datos, cargo, servicios, familia y novedades solo de esa persona', function () {
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::codigo(302, 'A', 'HIJO');
    $ana = PersonalFalso::empleado(['documento' => '11222333', 'fecha_ingreso' => '2010-01-01', 'publicos_anios' => 3, 'categoria' => 20,
        'licencias_adeudadas' => ['2015' => 12], 'vales' => true]);
    PersonalFalso::familiar();
    PersonalFalso::novedad(['monto' => 1234.5]);
    PersonalFalso::novedad(['anio' => 2025, 'monto' => 77.77]);
    PersonalFalso::familiar(['situacion' => 'S', 'nombre' => 'AJENO']);
    PersonalFalso::novedad(['situacion' => 'S', 'monto' => 9999]);
    $this->travelTo('2020-01-01 12:00');

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(FichaLegajo::class, ['empleado' => $ana->id])
        ->assertSee('GOMEZ ANA')->assertSee('P-984')->assertSee('11222333')
        ->set('pestania', 'cargo')->assertSee('01/01/2010')->assertSee('Categoría titular')
        ->set('pestania', 'servicios')->assertSee('13 a 0 m 0 d')
        ->set('pestania', 'complementarios')->assertSee('2015: 12 días')
        ->set('pestania', 'familia')->assertSee('GOMEZ LUZ')->assertSee('HIJO')->assertDontSee('AJENO')
        ->set('pestania', 'novedades')->assertSee('1.234,50')->assertSee('SEGURO')->assertDontSee('77,77')->assertDontSee('9.999')
        ->set('anio', 2025)->assertSee('77,77')->assertDontSee('1.234,50')
        ->set('pestania', 'baja')->assertSet('pestania', 'datos');
});

test('el pasivo tiene los datos de la baja y no los que el SCO no guarda', function () {
    $e = PersonalFalso::empleado(['estado' => 'pasivo', 'fecha_baja' => '2024-05-31', 'resolucion_baja' => '123/24']);

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(FichaLegajo::class, ['empleado' => $e->id])
        ->assertSee('Pasivo')->assertDontSee('Código postal')
        ->set('pestania', 'baja')->assertSee('31/05/2024')->assertSee('123/24');
});

test('si la persona figura activa y pasiva, la ficha lo avisa', function () {
    $activo = PersonalFalso::empleado();
    $pasivo = PersonalFalso::empleado(['estado' => 'pasivo']);
    PersonalFalso::empleado(['situacion' => 'S', 'estado' => 'pasivo']);

    $this->actingAs(PersonalFalso::usuario('personal_ver'))->get(route('personal.legajos.ficha', $activo->id))
        ->assertSee('También figura como pasivo')->assertSee(route('personal.legajos.ficha', $pasivo->id));
});

test('abrir una ficha queda registrado una vez; cambiar de pestaña no', function () {
    $user = PersonalFalso::usuario('personal_ver');
    $e = PersonalFalso::empleado();
    Livewire::actingAs($user)->test(FichaLegajo::class, ['empleado' => $e->id])->set('pestania', 'familia');

    expect(PersonalAcceso::all()->map->only(['user_id', 'situacion', 'legajo'])->all())->toBe([['user_id' => $user->id, 'situacion' => 'P', 'legajo' => 984]]);
});

test('una ficha que no existe da 404 y no se puede cambiar de persona desde el navegador', function () {
    $this->actingAs(PersonalFalso::usuario('personal_ver'))->get('/personal/legajos/999')->assertNotFound();
    Livewire::test(FichaLegajo::class, ['empleado' => PersonalFalso::empleado()->id])->set('empleado', 5);
})->throws(CannotUpdateLockedPropertyException::class);

test('la ficha de RRHH enlaza al legajo solo con vínculo, permiso y módulo prendido', function () {
    MitivFalso::crear();
    $mitiv = MitivFalso::empleadoRrhh(['legajo' => 984]);
    $sinVinculo = MitivFalso::empleadoRrhh(['legajo' => 985]);
    PersonalFalso::empleado(['estado' => 'pasivo', 'mitiv_empleado_id' => $mitiv]);
    $e = PersonalFalso::empleado(['mitiv_empleado_id' => $mitiv]);
    $enlace = route('personal.legajos.ficha', $e->id);

    $ambos = PersonalFalso::usuario('rrhh_ver', 'personal_ver');
    Livewire::actingAs($ambos)->test(FichaEmpleado::class, ['empleado' => $mitiv])->assertSee($enlace);
    Livewire::actingAs($ambos)->test(FichaEmpleado::class, ['empleado' => $sinVinculo])->assertDontSee('/personal/legajos/');
    Livewire::actingAs(PersonalFalso::usuario('rrhh_ver'))->test(FichaEmpleado::class, ['empleado' => $mitiv])->assertDontSee($enlace);
    config(['sirex.personal_modo' => 'apagado']);
    Livewire::actingAs($ambos)->test(FichaEmpleado::class, ['empleado' => $mitiv])->assertDontSee($enlace);
});
