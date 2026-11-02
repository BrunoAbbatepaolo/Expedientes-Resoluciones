<?php

use App\Livewire\ListaUsuario;
use App\Models\Audit;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->mesa = Oficina::factory()->create(['nombre' => 'MESA DE ENTRADAS']);
    $this->archivo = Oficina::factory()->create(['nombre' => 'ARCHIVO MESA']);
    $this->otra = Oficina::factory()->create(['nombre' => 'CONTADURIA']);

    // Ve expedientes en todas sus oficinas; edita solo en Mesa de entradas.
    $this->ana = User::factory()->create(['nombre' => 'Ana']);
    Permiso::setOficinaAsignada($this->ana->id, $this->mesa->id);
    Permiso::agregarOficina($this->ana->id, $this->archivo->id);
    Permiso::create(['user_id' => $this->ana->id, 'nombre' => 'expediente_ver']);
    Permiso::create(['user_id' => $this->ana->id, 'nombre' => 'expediente_editar', 'oficina_id' => $this->mesa->id]);
});

test('con dos oficinas actúa desde la principal y los permisos dependen de la oficina elegida', function () {
    $this->actingAs($this->ana);
    $ana = $this->ana->fresh();

    expect($ana->oficinasIds())->toBe([$this->mesa->id, $this->archivo->id])
        ->and($ana->oficinaAsignadaId())->toBe($this->mesa->id)
        ->and($ana->permiso('expediente_ver'))->toBeTrue()
        ->and($ana->permiso('expediente_editar'))->toBeTrue();

    session([User::SESION_OFICINA => $this->archivo->id]);
    $ana = $this->ana->fresh();
    expect($ana->oficinaAsignadaId())->toBe($this->archivo->id)
        ->and($ana->oficinaIdPara('resolucion_ver'))->toBe($this->archivo->id)
        ->and($ana->permiso('expediente_ver'))->toBeTrue()
        ->and($ana->permiso('expediente_editar'))->toBeFalse();
});

test('una oficina ajena en la sesión se ignora y la sesión no afecta a otros usuarios', function () {
    $beto = User::factory()->create();
    Permiso::setOficinaAsignada($beto->id, $this->otra->id);
    Permiso::agregarOficina($beto->id, $this->archivo->id);

    $this->actingAs($this->ana);
    session([User::SESION_OFICINA => $this->otra->id]);
    expect($this->ana->fresh()->oficinaAsignadaId())->toBe($this->mesa->id);

    session([User::SESION_OFICINA => $this->archivo->id]);
    expect($beto->fresh()->oficinaAsignadaId())->toBe($this->otra->id); // Beto no es el logueado: su principal
});

test('el selector del menú cambia de oficina por toda la sesión, sin falsos avisos y con constancia', function () {
    $this->actingAs($this->ana)->get(route('expedientes'))
        ->assertSee('Trabajando en')->assertSee('ARCHIVO MESA');

    $this->withSession(['entrantes_vistos' => ['resoluciones' => 3]])
        ->from(route('expedientes'))
        ->post(route('oficina.activa'), ['oficina' => $this->archivo->id])
        ->assertRedirect(route('expedientes'))
        ->assertSessionHas(User::SESION_OFICINA, $this->archivo->id)
        ->assertSessionMissing('entrantes_vistos');

    expect(Audit::where('event', 'cambio_oficina')->count())->toBe(1);

    $this->post(route('oficina.activa'), ['oficina' => $this->otra->id])->assertForbidden();
});

test('con una sola oficina no hay selector', function () {
    $solo = User::factory()->create();
    Permiso::setOficinaAsignada($solo->id, $this->mesa->id);
    Permiso::create(['user_id' => $solo->id, 'nombre' => 'expediente_ver']);

    $this->actingAs($solo)->get(route('expedientes'))->assertOk()->assertDontSee('Trabajando en');
});

test('Usuarios: se agregan y quitan oficinas, la lista las muestra todas y los permisos se editan por oficina', function () {
    $admin = User::factory()->create();
    Permiso::setOficinaAsignada($admin->id, $this->otra->id);
    foreach (['lista_usuario_ver', 'lista_usuario_editar'] as $p) {
        Permiso::create(['user_id' => $admin->id, 'nombre' => $p]);
    }
    $beto = User::factory()->create(['nombre' => 'Beto']);
    Permiso::setOficinaAsignada($beto->id, $this->mesa->id);

    $lista = Livewire::actingAs($admin)->test(ListaUsuario::class)
        ->call('editarOficina', $beto->id)
        ->set('oficinaExtra', $this->archivo->id)->call('agregarOficinaExtra')
        ->assertSee('MESA DE ENTRADAS · ARCHIVO MESA');
    expect($beto->fresh()->oficinasIds())->toBe([$this->mesa->id, $this->archivo->id]);

    // Permisos: en todas ve; solo en el archivo, además edita. Los globales no se guardan por oficina.
    $lista->call('seleccionarUsuario', $beto->id)
        ->set('permisos.expediente_ver', true)->call('guardarPermisos')
        ->set('alcancePermisos', (string) $this->archivo->id)
        ->assertSet('heredados', ['expediente_ver' => true])
        ->set('permisos.expediente_editar', true)->set('permisos.rrhh_ver', true)->call('guardarPermisos');

    $filas = Permiso::where('user_id', $beto->id)->where('nombre', '<>', 'oficina_asignada')->get(['nombre', 'oficina_id']);
    expect($filas->map(fn ($f) => $f->nombre.'@'.($f->oficina_id ?? 'todas'))->sort()->values()->all())
        ->toBe(['expediente_editar@'.$this->archivo->id, 'expediente_ver@todas']);

    // Quitar la oficina borra sus permisos propios; la última no se puede quitar.
    $lista->call('editarOficina', $beto->id)->call('quitarOficinaDe', $this->archivo->id)
        ->call('quitarOficinaDe', $this->mesa->id)->assertDispatched('toast', type: 'error');
    expect($beto->fresh()->oficinasIds())->toBe([$this->mesa->id])
        ->and(Permiso::where('user_id', $beto->id)->where('nombre', 'expediente_editar')->exists())->toBeFalse();
});

test('Usuarios: elegir como principal una de sus otras oficinas las intercambia sin perder ninguna', function () {
    $admin = User::factory()->create();
    Permiso::setOficinaAsignada($admin->id, $this->otra->id);
    foreach (['lista_usuario_ver', 'lista_usuario_editar'] as $p) {
        Permiso::create(['user_id' => $admin->id, 'nombre' => $p]);
    }

    Livewire::actingAs($admin)->test(ListaUsuario::class)
        ->call('editarOficina', $this->ana->id)
        ->set('oficina_id', $this->archivo->id)
        ->assertSee('Al guardar se intercambian: MESA DE ENTRADAS queda como otra de sus oficinas.')
        ->call('guardarOficina');

    expect($this->ana->fresh()->oficinasIds())->toBe([$this->archivo->id, $this->mesa->id])
        ->and(Permiso::where('user_id', $this->ana->id)->where('nombre', 'expediente_editar')->value('oficina_id'))->toBe($this->mesa->id);
});

test('Usuarios: la lista para agregar no ofrece la oficina elegida como principal', function () {
    $admin = User::factory()->create();
    Permiso::setOficinaAsignada($admin->id, $this->otra->id);
    foreach (['lista_usuario_ver', 'lista_usuario_editar'] as $p) {
        Permiso::create(['user_id' => $admin->id, 'nombre' => $p]);
    }
    $beto = User::factory()->create();
    Permiso::setOficinaAsignada($beto->id, $this->mesa->id);

    // La opción aparece en varios selectores de la página; al elegirla como principal sale solo de "agregar".
    $opcion = '<option value="'.$this->otra->id.'">CONTADURIA</option>';
    $lista = Livewire::actingAs($admin)->test(ListaUsuario::class)->call('editarOficina', $beto->id);
    $antes = substr_count($lista->html(), $opcion);

    $lista->set('oficina_id', $this->otra->id);
    expect(substr_count($lista->html(), $opcion))->toBe($antes - 1);
});

test('la migración pasa a "todas sus oficinas" los permisos viejos con oficina y crea la membresía si faltaba', function () {
    $viejo = User::factory()->create();
    DB::connection('mysql_admin')->table('permisos')->insert([
        ['user_id' => $viejo->id, 'nombre' => 'expediente_ver', 'oficina_id' => $this->otra->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $migracion = require database_path('migrations/2026_11_01_100000_permisos_por_oficina.php');
    $migracion->up();

    $viejo = $viejo->fresh();
    expect($viejo->oficinasIds())->toBe([$this->otra->id])
        ->and($viejo->permiso('expediente_ver'))->toBeTrue()
        ->and(Permiso::where('user_id', $viejo->id)->where('nombre', 'expediente_ver')->value('oficina_id'))->toBeNull();
});
