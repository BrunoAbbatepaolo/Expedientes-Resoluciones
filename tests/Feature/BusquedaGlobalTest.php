<?php

use App\Livewire\BusquedaGlobal;
use App\Models\Expediente;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Models\User;
use App\Services\Resoluciones\CircuitoPases;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

beforeEach(function () {
    MitivFalso::crear();
    $this->oficina = Oficina::factory()->create();
    $this->user = User::factory()->create();
    Permiso::setOficinaAsignada($this->user->id, $this->oficina->id);
    Permiso::create(['user_id' => $this->user->id, 'nombre' => 'expediente_ver']);
});

test('busca en el IPV y en los registros de mi oficina', function () {
    MitivFalso::expediente('4455/440-2026', 'SOSA, MARTA');
    Expediente::factory()->create(['num_exp' => '4455/440-2026', 'causante' => 'SOSA, MARTA', 'oficina_id' => $this->oficina->id]);

    Livewire::actingAs($this->user)
        ->test(BusquedaGlobal::class)
        ->set('q', '4455')
        ->assertSee('Expedientes del IPV')
        ->assertSee('Registrados en mi oficina')
        ->assertSee('4455/440-2026');
});

test('no busca con menos de 3 caracteres ni muestra lo que no puede ver', function () {
    MitivFalso::expediente('4455/440-2026', 'SOSA, MARTA');
    $sinPermiso = User::factory()->create();

    Livewire::actingAs($this->user)->test(BusquedaGlobal::class)->set('q', '44')->assertDontSee('4455/440-2026');
    Livewire::actingAs($sinPermiso)->test(BusquedaGlobal::class)->set('q', '4455')->assertDontSee('4455/440-2026');
});

test('RRHH encuentra empleados y quien no tiene permiso no los ve', function () {
    $oficina = MitivFalso::oficinaRrhh('DPTO. COMPUTOS');
    $empleado = MitivFalso::empleadoRrhh(['apellido' => 'ZAPATA', 'nombre' => 'RITA', 'oficina_id' => $oficina]);

    Livewire::actingAs($this->user)
        ->test(BusquedaGlobal::class)
        ->set('q', 'zapata')
        ->assertDontSee('ZAPATA');

    Permiso::create(['user_id' => $this->user->id, 'nombre' => 'rrhh_ver']);
    $this->app->forgetScopedInstances(); // en la app real, cada request arma su alcance

    Livewire::actingAs($this->user->fresh())
        ->test(BusquedaGlobal::class)
        ->set('q', 'zapata')
        ->assertSee('Personal')
        ->assertSee('ZAPATA, RITA')
        ->assertSee(route('rrhh.ficha', $empleado));
});

test('busca resoluciones propias y recibidas por pase y enlaza con la lista filtrada', function () {
    Permiso::create(['user_id' => $this->user->id, 'nombre' => 'resolucion_ver']);
    $this->app->forgetScopedInstances();

    Resolucion::factory()->create([
        'oficina_id' => $this->oficina->id,
        'numero_resolucion' => '950/2026',
        'numero_exp' => '1234/440-2026',
    ]);
    Resolucion::factory()->create([
        'oficina_id' => $this->oficina->id,
        'numero_resolucion' => null,
        'numero_exp' => '5566/440-2026',
    ]);

    $origen = Oficina::factory()->create();
    $emisor = User::factory()->create();
    Permiso::setOficinaAsignada($emisor->id, $origen->id);
    Permiso::create(['user_id' => $emisor->id, 'nombre' => 'resolucion_editar']);

    $recibida = Resolucion::factory()->create([
        'oficina_id' => $origen->id,
        'numero_resolucion' => '951/2026',
        'numero_exp' => '7788/440-2026',
    ]);
    app(CircuitoPases::class)->enviar($recibida, $this->oficina->id, array_key_first(ResolucionPase::MOTIVOS), null, $emisor);

    $ajena = Oficina::factory()->create();
    Resolucion::factory()->create([
        'oficina_id' => $ajena->id,
        'numero_resolucion' => '952/2026',
        'numero_exp' => '9900/440-2026',
    ]);

    $usuario = $this->user->fresh();

    Livewire::actingAs($usuario)
        ->test(BusquedaGlobal::class)
        ->set('q', '950')
        ->assertSee('Resolución 950/2026')
        ->assertSeeHtml(route('resoluciones', ['q' => '950/2026']))
        ->set('q', '5566')
        ->assertSeeHtml(route('resoluciones', ['q' => '5566/440-2026']))
        ->set('q', '951')
        ->assertSee('Resolución 951/2026')
        ->assertSeeHtml(route('resoluciones', ['q' => '951/2026']))
        ->set('q', '952')
        ->assertDontSee('952/2026');
});
