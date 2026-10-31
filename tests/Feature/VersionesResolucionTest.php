<?php

use App\Livewire\Bandeja;
use App\Livewire\CrearResolucion;
use App\Livewire\EntrantesBadge;
use App\Livewire\Resoluciones;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Models\ResolucionVersion;
use App\Models\User;
use App\Services\Resoluciones\CircuitoPases;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

function usuarioConResoluciones(Oficina $oficina, array $permisos = ['resolucion_ver', 'resolucion_editar']): User
{
    $user = User::factory()->create();
    Permiso::setOficinaAsignada($user->id, $oficina->id);
    foreach ($permisos as $permiso) {
        Permiso::create(['user_id' => $user->id, 'nombre' => $permiso]);
    }

    return $user;
}

/** Una Cancelación 8042 creada con la plantilla completa. */
function cancelacionGuardada(User $user): Resolucion
{
    Livewire::actingAs($user)->test(CrearResolucion::class, ['tipo' => 'Cancelacion8042'])
        ->call('usarPlantilla')
        ->set('datos.num_exp', '1234/440-2026')->set('datos.num_res', '700/2026')
        ->set('datos.manzana', 'B')->set('datos.lote', '6')->set('datos.nombre_barrio', 'Lomas')
        ->set('datos.nombre_titular', 'Maria Brizuela')->set('datos.dni_titular', '16.784.569')
        ->set('datos.num_dictamen', '1874/26')
        ->call('guardarPlantilla')->assertHasNoErrors();

    return Resolucion::sole();
}

function textoDe(?string $html): string
{
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES)));
}

beforeEach(function () {
    MitivFalso::crear();
    MitivFalso::expediente('1234/440-2026', 'GARCIA, ANA');
    $this->origen = Oficina::factory()->create(['nombre' => 'DESPACHO']);
    $this->destino = Oficina::factory()->create(['nombre' => 'RECUPERO']);
    $this->enOrigen = usuarioConResoluciones($this->origen);
    $this->enDestino = usuarioConResoluciones($this->destino);
    $this->circuito = app(CircuitoPases::class);
});

test('rechazada: la oficina que la envió la ve en Rechazadas con el motivo, recibe el aviso y puede reenviarla', function () {
    $res = Resolucion::create(['oficina_id' => $this->origen->id, 'numero_exp' => '1234/440-2026', 'numero_resolucion' => '501/2026', 'fecha' => '2026-10-20', 'plantilla' => '<p>Texto.</p>']);
    $badge = Livewire::actingAs($this->enOrigen)->test(EntrantesBadge::class, ['de' => 'resoluciones', 'variante' => 'grupo'])
        ->assertNotDispatched('toast');

    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', 'Para cumplir', $this->enOrigen);
    $this->circuito->rechazar($pase, 'Falta la firma del interventor', $this->enDestino);

    $badge->call('actualizar')
        ->assertDispatched('toast', fn ($evento, $datos) => $datos['titulo'] === 'Te rechazaron una resolución'
            && $datos['url'] === route('resoluciones.bandeja', ['tab' => 'rechazadas']))
        ->assertSeeHtml('sirex-grupo-contador');
    expect($this->enOrigen->resolucionesRechazadasCount())->toBe(1)
        ->and($this->enDestino->resolucionesRechazadasCount())->toBe(0);

    Livewire::actingAs($this->enOrigen)->withQueryParams(['tab' => 'rechazadas'])->test(Bandeja::class)
        ->assertSee('Resolución 501/2026')->assertSee('Motivo del rechazo: Falta la firma del interventor')
        ->call('reenviar', $pase->id)->assertDispatched('toast', type: 'success')
        ->assertSee('No te rechazaron resoluciones.');

    $nuevo = ResolucionPase::latest('id')->first();
    expect($nuevo)->id->not->toBe($pase->id)->estado->toBe('enviado')
        ->oficina_destino_id->toBe($this->destino->id)->observacion->toBe('Para cumplir')
        ->and($this->enOrigen->resolucionesRechazadasCount())->toBe(0);
});

test('una rechazada que se eliminó sale de Rechazadas; el destino no puede reenviar lo que rechazó', function () {
    $res = Resolucion::create(['oficina_id' => $this->origen->id, 'numero_exp' => '1234/440-2026', 'numero_resolucion' => '502/2026', 'fecha' => '2026-10-20', 'plantilla' => '<p>Texto.</p>']);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enOrigen);
    $this->circuito->rechazar($pase, 'No corresponde', $this->enDestino);

    Livewire::actingAs($this->enDestino)->test(Bandeja::class)->call('reenviar', $pase->id)->assertDispatched('toast', type: 'error');
    expect(ResolucionPase::count())->toBe(1);

    $res->delete();
    expect($this->enOrigen->resolucionesRechazadasCount())->toBe(0);
});

test('corregir tras un rechazo: se edita la misma resolución, queda la versión anterior y se puede ver', function () {
    $res = cancelacionGuardada($this->enOrigen);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enOrigen);

    // Mientras la tiene la otra oficina no se corrige ni se modifica.
    Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelacion8042', 'corregir' => $res->id])
        ->assertSet('corrigiendoId', null)->assertDispatched('toast', type: 'error');
    Livewire::actingAs($this->enOrigen)->test(Resoluciones::class)
        ->assertDontSee('Corregir documento')
        ->call('cargarResolucion', $res->id)->set('resolucionForm.cod_casa', '9')->call('guardarEdicion')
        ->assertDispatched('toast', type: 'error');
    expect($res->fresh()->cod_casa)->toBe('6')->and(ResolucionVersion::count())->toBe(0);

    $this->circuito->rechazar($pase, 'El lote es el 7', $this->enDestino);

    Livewire::actingAs($this->enOrigen)->test(Resoluciones::class)->assertSee('Corregir documento');
    Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelacion8042', 'corregir' => $res->id])
        ->assertSet('corrigiendoId', $res->id)->assertSet('modo', 'plantilla')
        ->assertSet('datos.num_res', '700/2026')->assertSet('datos.lote', '6')
        ->assertSee('Corregir resolución')
        ->set('datos.lote', '7')
        ->call('guardarPlantilla')->assertHasNoErrors();

    $res->refresh();
    $version = ResolucionVersion::sole();
    expect(Resolucion::count())->toBe(1)
        ->and($res)->cod_casa->toBe('7')->numero_resolucion->toBe('700/2026')->oficina_id->toBe($this->origen->id)
        ->and(textoDe($res->documento_html))->toContain('LOTE 7')
        ->and($version)->version->toBe(1)->cod_casa->toBe('6')->user_id->toBe($this->enOrigen->id)
        ->resolucion_pase_id->toBe($pase->id)
        ->and(textoDe($version->documento_html))->toContain('LOTE 6');

    // El historial lista la versión y su hoja muestra el documento anterior, con el aviso.
    Livewire::actingAs($this->enOrigen)->test(Resoluciones::class)->call('verHistorial', $res->id)
        ->assertSee('Versión 1')->assertSee('Rechazo: El lote es el 7');
    $this->actingAs($this->enOrigen)->get(route('resoluciones.version', [$res, $version]))
        ->assertOk()->assertSee('Versión anterior n.º 1')->assertSeeText('LOTE 6')->assertDontSeeText('LOTE 7');

    // Otra oficina no la ve; una versión de otra resolución da 404.
    $otra = Resolucion::create(['oficina_id' => $this->destino->id, 'numero_exp' => '1234/440-2026', 'fecha' => '2026-10-20', 'plantilla' => '<p>x</p>']);
    $this->actingAs(usuarioConResoluciones(Oficina::factory()->create()))->get(route('resoluciones.version', [$res, $version]))->assertForbidden();
    $this->actingAs($this->enDestino)->get(route('resoluciones.version', [$otra, $version]))->assertNotFound();
});

test('"Modificar datos" también guarda la versión anterior', function () {
    $res = cancelacionGuardada($this->enOrigen);

    Livewire::actingAs($this->enOrigen)->test(Resoluciones::class)
        ->call('cargarResolucion', $res->id)->set('resolucionForm.cod_casa', '9')->call('guardarEdicion')
        ->assertHasNoErrors();

    expect($res->fresh()->cod_casa)->toBe('9')
        ->and(ResolucionVersion::sole())->cod_casa->toBe('6')->resolucion_pase_id->toBeNull();
});

test('corregir solo la oficina que la creó y solo las que tienen documento de plantilla', function () {
    $res = cancelacionGuardada($this->enOrigen);

    Livewire::actingAs($this->enDestino)->test(CrearResolucion::class, ['tipo' => 'Cancelacion8042', 'corregir' => $res->id])->assertForbidden();
    Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelaciones', 'corregir' => $res->id])->assertNotFound();

    $vieja = Resolucion::create(['oficina_id' => $this->origen->id, 'numero_exp' => '1234/440-2026', 'fecha' => '2026-10-20', 'plantilla' => '<p>Texto viejo.</p>']);
    Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelacion8042', 'corregir' => $vieja->id])->assertNotFound();
});

test('corregir una personalizada: abre el texto guardado en el editor y guarda la versión anterior', function () {
    $c = Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelaciones'])->call('usarPersonalizado');
    $editado = preg_replace('#<span class="marcador-dato[^"]*">\[[^\]]*\]</span>#u', 'XX', $c->get('plantilla'));
    $c->set('plantilla', str_replace('Es por lo considerado que', 'PRIMERA REDACCION', $editado))
        ->set('datos.num_exp', '1234/440-2026')->set('datos.num_res', '77/2026')
        ->call('guardarPersonalizado')->assertHasNoErrors();
    $res = Resolucion::sole();

    $corregir = Livewire::actingAs($this->enOrigen)->test(CrearResolucion::class, ['tipo' => 'Cancelaciones', 'corregir' => $res->id])
        ->assertSet('modo', 'personalizado')->assertSet('datos.num_res', '77/2026');
    expect($corregir->get('plantilla'))->toContain('PRIMERA REDACCION');

    $corregir->set('plantilla', str_replace('PRIMERA REDACCION', 'SEGUNDA REDACCION', $corregir->get('plantilla')))
        ->call('guardarPersonalizado')->assertHasNoErrors();

    expect(Resolucion::count())->toBe(1)
        ->and($res->fresh()->plantilla)->toContain('SEGUNDA REDACCION')->not->toContain('PRIMERA REDACCION')
        ->and(ResolucionVersion::sole()->plantilla)->toContain('PRIMERA REDACCION');
});
