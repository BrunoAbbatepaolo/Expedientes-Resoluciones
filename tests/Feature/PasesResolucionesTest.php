<?php

use App\Livewire\Bandeja;
use App\Livewire\EntrantesBadge;
use App\Livewire\Oficinas;
use App\Livewire\Resoluciones;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Resolucion;
use App\Models\ResolucionPase;
use App\Models\User;
use App\Services\Resoluciones\CircuitoPases;
use App\Services\Resoluciones\Numeracion;
use Livewire\Livewire;

/** Usuario de una oficina con permisos de resoluciones. */
function usuarioCircuito(Oficina $oficina, array $permisos = ['resolucion_ver', 'resolucion_editar']): User
{
    $user = User::factory()->create();
    Permiso::setOficinaAsignada($user->id, $oficina->id);
    foreach ($permisos as $permiso) {
        Permiso::create(['user_id' => $user->id, 'nombre' => $permiso]);
    }

    return $user;
}

function resolucionCircuito(Oficina $oficina, array $atributos = []): Resolucion
{
    return Resolucion::create($atributos + [
        'oficina_id' => $oficina->id,
        'numero_exp' => '100/440-2026',
        'numero_resolucion' => '501/2026',
        'fecha' => '2026-10-20',
        'plantilla' => '<p>Texto de la resolución para imprimir.</p>',
    ]);
}

beforeEach(function () {
    $this->despacho = Oficina::factory()->create(['nombre' => 'DESPACHO']);
    $this->destino = Oficina::factory()->create(['nombre' => 'RECUPERO']);
    $this->otra = Oficina::factory()->create(['nombre' => 'CONTADURIA']);
    $this->enDespacho = usuarioCircuito($this->despacho);
    $this->enDestino = usuarioCircuito($this->destino);
    $this->circuito = app(CircuitoPases::class);
});

test('circuito completo: se envía, el destino la acepta, queda en sus pendientes y la finaliza; el origen guarda la constancia', function () {
    $res = resolucionCircuito($this->despacho);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)
        ->call('abrirEnvio', $res->id)
        ->set('envioDestino', $this->destino->id)->set('envioObservacion', 'Para cumplir')
        ->call('enviar')->assertHasNoErrors();

    $pase = ResolucionPase::sole();
    expect($pase)->estado->toBe('enviado')
        ->oficina_origen_id->toBe($this->despacho->id)
        ->oficina_destino_id->toBe($this->destino->id)
        ->usuario_envia_id->toBe($this->enDespacho->id)
        ->motivo->toBe('cumplimiento');
    expect($this->enDestino->resolucionesEntrantesCount())->toBe(1);

    Livewire::actingAs($this->enDestino)->test(Bandeja::class)
        ->assertSee('Resolución 501/2026')->assertSee('Para cumplir')
        ->call('aceptar', $pase->id)
        ->set('tab', 'pendientes')->assertSee('Resolución 501/2026')->assertSee('nadie todavía');

    expect($pase->fresh())->estado->toBe('aceptado')->usuario_recibe_id->toBe($this->enDestino->id)->fecha_recepcion->not->toBeNull();

    Livewire::actingAs($this->enDestino)->test(Bandeja::class, ['tab' => 'pendientes'])->call('finalizar', $pase->id);
    expect($pase->fresh()->finalizado_at)->not->toBeNull()
        ->and(ResolucionPase::query()->pendientesDe($this->destino->id)->count())->toBe(0);

    Livewire::actingAs($this->enDespacho)->test(Bandeja::class, ['tab' => 'enviados'])
        ->assertSee('Resolución 501/2026')->assertSee('Aceptada')->assertSee('RECUPERO');
});

test('la oficina destino ve la resolución y su PDF pero no la edita; una tercera oficina no la ve', function () {
    $res = resolucionCircuito($this->despacho);
    $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))->assertOk();
    expect(Resolucion::query()->visiblesPara($this->enDestino)->pluck('id')->all())->toBe([$res->id]);
    Livewire::actingAs($this->enDestino)->test(Resoluciones::class)
        ->assertSee('Resolución 501/2026')->assertDontSee('cargarResolucion('.$res->id.')')
        ->call('cargarResolucion', $res->id)->assertForbidden();

    $deOtra = usuarioCircuito($this->otra);
    $this->actingAs($deOtra)->get(route('resoluciones.imprimir', $res))->assertForbidden();
    expect(Resolucion::query()->visiblesPara($deOtra)->count())->toBe(0);
});

test('no se envía sin número (las notas sí), ni dos veces, ni a la propia oficina, ni desde otra oficina', function () {
    $sinNumero = resolucionCircuito($this->despacho, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones']);
    expect(fn () => $this->circuito->enviar($sinNumero, $this->destino->id, 'cumplimiento', null, $this->enDespacho))
        ->toThrow(DomainException::class, 'número de resolución');

    $nota = resolucionCircuito($this->despacho, ['numero_resolucion' => null, 'tipo' => 'AplicarPagos']);
    expect($this->circuito->enviar($nota, $this->destino->id, 'conocimiento', null, $this->enDespacho)->estado)->toBe('enviado');

    $res = resolucionCircuito($this->despacho);
    $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    expect(fn () => $this->circuito->enviar($res, $this->otra->id, 'cumplimiento', null, $this->enDespacho))->toThrow(DomainException::class, 'ya fue enviada')
        ->and(fn () => $this->circuito->enviar(resolucionCircuito($this->despacho), $this->despacho->id, 'cumplimiento', null, $this->enDespacho))->toThrow(DomainException::class, 'distinta')
        ->and(fn () => $this->circuito->enviar(resolucionCircuito($this->despacho), $this->otra->id, 'cumplimiento', null, $this->enDestino))->toThrow(DomainException::class, 'creó');
});

test('rechazar exige motivo, devuelve la resolución al origen y se puede reenviar', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    Livewire::actingAs($this->enDestino)->test(Bandeja::class)
        ->call('abrirRechazo', $pase->id)->set('motivoRechazo', 'no')->call('rechazar')->assertHasErrors('motivoRechazo')
        ->set('motivoRechazo', 'Falta la firma del interventor')->call('rechazar')->assertHasNoErrors()->assertSet('rechazandoId', null);

    expect($pase->fresh())->estado->toBe('rechazado')->observacion_recepcion->toBe('Falta la firma del interventor')
        ->and(Resolucion::query()->visiblesPara($this->enDestino)->count())->toBe(0);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->assertSee('Rechazada por RECUPERO')->assertSee('Reenviar a una oficina');
    expect($this->circuito->enviar($res, $this->otra->id, 'cumplimiento', null, $this->enDespacho)->estado)->toBe('enviado');
});

test('solo el destino acepta, solo el origen cancela, y un pase ya recibido no se cancela ni se vuelve a recibir', function () {
    $pase = $this->circuito->enviar(resolucionCircuito($this->despacho), $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    expect(fn () => $this->circuito->aceptar($pase, null, usuarioCircuito($this->otra)))->toThrow(DomainException::class, 'no es para tu oficina')
        ->and(fn () => $this->circuito->cancelar($pase, $this->enDestino))->toThrow(DomainException::class, 'lo envió');

    $this->circuito->aceptar($pase, 'Recibida', $this->enDestino);
    expect(fn () => $this->circuito->cancelar($pase, $this->enDespacho))->toThrow(DomainException::class, 'no se puede cancelar')
        ->and(fn () => $this->circuito->rechazar($pase, 'Motivo largo', $this->enDestino))->toThrow(DomainException::class, 'ya fue recibido');

    // Recibir no exige editar: alguien que solo ve resoluciones en el destino la finaliza y queda registrado.
    $soloVer = usuarioCircuito($this->destino, ['resolucion_ver']);
    $this->circuito->finalizar($pase, $soloVer);
    expect($pase->fresh()->finalizado_por_user_id)->toBe($soloVer->id)
        ->and(fn () => $this->circuito->finalizar($pase, usuarioCircuito($this->destino, [])))->toThrow(DomainException::class, 'permiso');

    $otro = $this->circuito->enviar(resolucionCircuito($this->despacho, ['numero_resolucion' => '502/2026']), $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $this->circuito->cancelar($otro, $this->enDespacho);
    expect($otro->fresh()->estado)->toBe('cancelado')->and($this->enDestino->resolucionesEntrantesCount())->toBe(0);
});

test('la copia que queda en el expediente se marca y se desmarca desde la lista', function () {
    $res = resolucionCircuito($this->despacho);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('marcarCopiaExpediente', $res->id, true)->assertSee('Copia en expte.');
    expect($res->fresh())->copia_expediente_at->not->toBeNull()->copia_expediente_user_id->toBe($this->enDespacho->id);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('marcarCopiaExpediente', $res->id, false);
    expect($res->fresh()->copia_expediente_at)->toBeNull();
});

test('número: sugiere el siguiente del año aunque haya formatos viejos, exige número/año sin ceros y no lo repite', function () {
    resolucionCircuito($this->despacho, ['numero_resolucion' => '0000600/2026']);
    resolucionCircuito($this->despacho, ['numero_resolucion' => '2108/26']);
    resolucionCircuito($this->despacho, ['numero_resolucion' => '9999/2025']);
    $this->travelTo('2026-10-20');

    expect(Numeracion::siguiente())->toBe('2109/2026')
        ->and(Numeracion::siguiente(2025))->toBe('10000/2025')
        ->and(Numeracion::error('12-2026', $this->enDespacho))->toContain('sin ceros adelante')
        ->and(Numeracion::error('0000123/2026', $this->enDespacho))->toContain('sin ceros adelante')
        ->and(Numeracion::error('2110/2025', $this->enDespacho, null, '2026-10-20'))->toContain('fecha de la resolución (2026)')
        ->and(Numeracion::error('2110/2026', $this->enDespacho, null, '2026-10-20'))->toBeNull()
        // Año corto o completo: los dos valen y son el mismo número.
        ->and(Numeracion::error('2110/26', $this->enDespacho, null, '2026-10-20'))->toBeNull()
        ->and(Numeracion::error('2110/25', $this->enDespacho, null, '2026-10-20'))->toContain('fecha de la resolución (2026)')
        ->and(Numeracion::error('600/26', $this->enDespacho))->toContain('Ya hay')
        ->and(Numeracion::error('2110/202', $this->enDespacho))->toContain('sin ceros adelante')
        ->and(Numeracion::error('600/2026', $this->enDespacho))->toContain('Ya hay')
        ->and(Numeracion::error('2108/2026', $this->enDespacho))->toContain('Ya hay')
        ->and(Numeracion::error('2110/2026', $this->enDespacho))->toBeNull();

    // Una resolución vieja con formato viejo se sigue pudiendo editar sin cambiar el número.
    $vieja = Resolucion::where('numero_resolucion', '2108/26')->sole();
    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)
        ->call('cargarResolucion', $vieja->id)->set('resolucionForm.fecha', '2026-10-01')->call('guardarEdicion')->assertHasNoErrors()
        ->call('cargarResolucion', $vieja->id)->set('resolucionForm.numero_resolucion', '12-2026')->call('guardarEdicion')->assertHasErrors('resolucionForm.numero_resolucion')
        // Cambiar la fecha a otro año sin cambiar el número: el año tiene que seguir coincidiendo.
        ->call('cargarResolucion', $vieja->id)->set('resolucionForm.fecha', '2025-12-30')->call('guardarEdicion')->assertHasErrors('resolucionForm.numero_resolucion');
});

test('con oficinas numeradoras marcadas, solo ellas asignan números; se marcan desde Oficinas y puede haber más de una', function () {
    $admin = User::factory()->create();
    Permiso::create(['user_id' => $admin->id, 'nombre' => 'lista_usuario_editar']);
    Permiso::create(['user_id' => $admin->id, 'nombre' => 'lista_usuario_ver']);

    $pantalla = Livewire::actingAs($admin)->test(Oficinas::class)->call('alternarNumeradora', $this->destino->id)->call('alternarNumeradora', $this->despacho->id);
    expect(Oficina::numeradorasDeResoluciones())->toEqualCanonicalizing([$this->despacho->id, $this->destino->id])
        ->and(Numeracion::error('700/2026', $this->enDestino))->toBeNull();

    $pantalla->call('alternarNumeradora', $this->destino->id);
    expect(Oficina::numeradorasDeResoluciones())->toBe([$this->despacho->id]);

    expect(Numeracion::error('700/2026', $this->enDestino))->toContain('DESPACHO')
        ->and(Numeracion::error('700/2026', $this->enDespacho))->toBeNull()
        ->and(Numeracion::puedeNumerar($this->enDestino))->toBeFalse();

    Livewire::actingAs(User::factory()->create())->test(Oficinas::class)->call('alternarNumeradora', $this->otra->id)->assertForbidden();
});

test('la bandeja se apaga con la bandera y el badge del menú cuenta las entrantes', function () {
    $this->circuito->enviar(resolucionCircuito($this->despacho), $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    Livewire::actingAs($this->enDestino)->test(EntrantesBadge::class, ['de' => 'resoluciones'])->assertSee('1');
    $this->actingAs($this->enDestino)->get(route('resoluciones.bandeja'))->assertOk()->assertSee('Bandeja de resoluciones');
    $this->actingAs(User::factory()->create())->get(route('resoluciones.bandeja'))->assertForbidden();

    config(['sirex.pases_resoluciones' => false]);
    $this->actingAs($this->enDestino)->get(route('resoluciones.bandeja'))->assertNotFound();
});

test('no se puede eliminar una resolución mientras otra oficina la tiene', function () {
    Permiso::create(['user_id' => $this->enDespacho->id, 'nombre' => 'resolucion_eliminar']);
    $this->enDespacho->olvidarPermisos();
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('confirmarBorrado', $res->id)->call('borrar');
    expect($res->fresh()->trashed())->toBeFalse();

    $this->circuito->cancelar($pase, $this->enDespacho);
    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('confirmarBorrado', $res->id)->call('borrar');
    expect(Resolucion::withTrashed()->find($res->id)->trashed())->toBeTrue();
});

test('editar resoluciones sin resolucion_eliminar no permite borrar', function () {
    $res = resolucionCircuito($this->despacho);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)
        ->call('confirmarBorrado', $res->id)
        ->assertForbidden();

    expect($res->fresh()->trashed())->toBeFalse();
});

test('al asignar resolucion_numerar solo quienes lo tienen pueden asignar números en la oficina numeradora', function () {
    $this->despacho->update(['numera_resoluciones' => true]);
    $otroEnDespacho = User::factory()->create();
    Permiso::setOficinaAsignada($otroEnDespacho->id, $this->despacho->id);
    foreach (['resolucion_ver', 'resolucion_editar'] as $p) {
        Permiso::create(['user_id' => $otroEnDespacho->id, 'nombre' => $p]);
    }
    Permiso::create(['user_id' => $this->enDespacho->id, 'nombre' => 'resolucion_numerar']);
    $this->enDespacho->olvidarPermisos();

    expect(Numeracion::puedeNumerar($this->enDespacho))->toBeTrue()
        ->and(Numeracion::puedeNumerar($otroEnDespacho))->toBeFalse()
        ->and(Numeracion::error('700/2026', $this->enDespacho))->toBeNull()
        ->and(Numeracion::error('700/2026', $otroEnDespacho))->toContain('No tenés permiso para asignar números');
});

test('desde la hoja de la resolución: el destino la recibe y después la marca resuelta', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))
        ->assertOk()->assertSee('Entrante: falta recibirla')->assertSee('Recibir y marcar resuelta');
    // Quien la envió no ve los botones.
    $this->actingAs($this->enDespacho)->get(route('resoluciones.imprimir', $res))->assertDontSee('Recibir y marcar resuelta');

    $this->actingAs($this->enDestino)->post(route('resoluciones.pase', [$res, 'recibir']))
        ->assertRedirect(route('resoluciones.imprimir', $res))->assertSessionHas('pase_ok');
    expect($pase->fresh())->estado->toBe('aceptado')->finalizado_at->toBeNull();

    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))
        ->assertSee('Pendiente en tu oficina')->assertSee('Marcar resuelta')->assertDontSee('Recibir y marcar resuelta');

    $this->actingAs($this->enDestino)->post(route('resoluciones.pase', [$res, 'resolver']))->assertSessionHas('pase_ok');
    expect($pase->fresh()->finalizado_at)->not->toBeNull();
    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))->assertDontSee('Marcar resuelta');
});

test('desde la hoja: recibir y marcar resuelta de una vez, con solo ver resoluciones; sin pase o sin permiso no hace nada', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    // Sin permiso de resoluciones no ve la hoja ni mueve el pase.
    $sinPermiso = usuarioCircuito($this->destino, []);
    $this->actingAs($sinPermiso)->post(route('resoluciones.pase', [$res, 'recibir-resolver']))->assertForbidden();
    expect($pase->fresh()->estado)->toBe('enviado');

    // Solo lectura en la oficina destino: alcanza para recibir y marcar resuelta, y queda quién lo hizo.
    $soloVer = usuarioCircuito($this->destino, ['resolucion_ver']);
    $this->actingAs($soloVer)->get(route('resoluciones.imprimir', $res))->assertOk()->assertSee('Recibir y marcar resuelta');
    $this->actingAs($soloVer)->post(route('resoluciones.pase', [$res, 'recibir-resolver']))->assertSessionHas('pase_ok');
    expect($pase->fresh())->estado->toBe('aceptado')->finalizado_at->not->toBeNull()
        ->usuario_recibe_id->toBe($soloVer->id)->finalizado_por_user_id->toBe($soloVer->id);

    // Ya resuelta: no queda nada por atender.
    $this->actingAs($this->enDestino)->post(route('resoluciones.pase', [$res, 'resolver']))->assertSessionHas('pase_error');
    $this->actingAs($this->enDestino)->post(route('resoluciones.pase', [$res, 'otra']))->assertNotFound();
});

test('el ítem Resoluciones del menú muestra las entrantes y avisa con un toast cuando llega una nueva', function () {
    $badge = Livewire::actingAs($this->enDestino)->test(EntrantesBadge::class, ['de' => 'resoluciones', 'variante' => 'grupo'])
        ->assertNotDispatched('toast')->assertDontSeeHtml('sirex-grupo-contador');

    $this->circuito->enviar(resolucionCircuito($this->despacho), $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $badge->call('actualizar')
        ->assertDispatched('toast', fn ($evento, $datos) => $datos['type'] === 'aviso' && $datos['titulo'] === 'Llegó una resolución'
            && $datos['url'] === route('resoluciones.bandeja'))
        ->assertSeeHtml('sirex-grupo-contador');

    // Ya avisado: el siguiente sondeo no repite el toast.
    $badge->call('actualizar')->assertNotDispatched('toast');
});

test('bandeja: quien solo ve resoluciones acepta y rechaza en su oficina, pero no envía ni cancela', function () {
    $soloVer = usuarioCircuito($this->destino, ['resolucion_ver']);
    $aceptar = $this->circuito->enviar(resolucionCircuito($this->despacho), $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $rechazar = $this->circuito->enviar(resolucionCircuito($this->despacho, ['numero_resolucion' => '502/2026']), $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    Livewire::actingAs($soloVer)->test(Bandeja::class)
        ->assertSee('Aceptar')->assertSee('Rechazar')
        ->call('aceptar', $aceptar->id)
        ->call('abrirRechazo', $rechazar->id)->set('motivoRechazo', 'Falta la firma')->call('rechazar')->assertHasNoErrors();

    expect($aceptar->fresh())->estado->toBe('aceptado')->usuario_recibe_id->toBe($soloVer->id)
        ->and($rechazar->fresh())->estado->toBe('rechazado')->usuario_recibe_id->toBe($soloVer->id);

    $propia = resolucionCircuito($this->destino, ['numero_resolucion' => '503/2026']);
    expect(fn () => $this->circuito->enviar($propia, $this->otra->id, 'cumplimiento', null, $soloVer))->toThrow(DomainException::class, 'permiso');

    $enviado = $this->circuito->enviar($propia, $this->otra->id, 'cumplimiento', null, $this->enDestino);
    Livewire::actingAs($soloVer)->test(Bandeja::class)->set('tab', 'enviados')->assertDontSee('Cancelar pase');
    expect(fn () => $this->circuito->cancelar($enviado, $soloVer))->toThrow(DomainException::class, 'permiso');
});

test('sin número una oficina que no numera la envía a numerar; Despacho asigna el número y vuelve editable a su dueña', function () {
    $this->despacho->update(['numera_resoluciones' => true]);
    $res = resolucionCircuito($this->destino, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones']);

    // Solo a una numeradora, y el motivo queda "para asignar número".
    expect(fn () => $this->circuito->enviar($res, $this->otra->id, 'cumplimiento', null, $this->enDestino))
        ->toThrow(DomainException::class, 'DESPACHO');
    Livewire::actingAs($this->enDestino)->test(Resoluciones::class)
        ->assertSee('Enviar a numerar')
        ->call('abrirEnvio', $res->id)->assertSet('envioSinNumero', true)->assertSet('envioDestino', $this->despacho->id)
        ->call('enviar')->assertHasNoErrors();
    $pase = ResolucionPase::sole();
    expect($pase->motivo)->toBe(ResolucionPase::NUMERAR);

    // Quien solo ve en Despacho no numera.
    $soloVe = usuarioCircuito($this->despacho, ['resolucion_ver']);
    expect(fn () => $this->circuito->numerarYDevolver($pase, '900/2026', $soloVe))->toThrow(DomainException::class);

    Livewire::actingAs($this->enDespacho)->test(Bandeja::class)
        ->assertSee('Asignar número')
        ->call('abrirNumerar', $pase->id)->assertSet('numeroAsignado', '1/2026')
        ->set('numeroAsignado', '900/26x')->call('numerar')->assertHasErrors('numeroAsignado')
        ->set('numeroAsignado', '900/2026')->call('numerar')->assertHasNoErrors();

    expect($res->fresh()->numero_resolucion)->toBe('900/2026')
        ->and($pase->fresh())->estado->toBe('aceptado')->finalizado_at->not->toBeNull()
        ->and($res->fresh()->paseActivo())->toBeNull()
        ->and(ResolucionPase::count())->toBe(1);

    // De vuelta en su oficina: la puede enviar a otra.
    expect($this->circuito->enviar($res->fresh(), $this->otra->id, 'cumplimiento', null, $this->enDestino)->estado)->toBe('enviado');
});

test('una resolución finalizada en destino vuelve a ser de su dueña: se modifica y se envía de nuevo', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $this->circuito->aceptarYFinalizar($pase, $this->enDestino);

    expect($res->fresh()->paseActivo())->toBeNull();
    // La oficina que la recibió la sigue viendo (constancia), pero no la edita.
    expect(Resolucion::query()->visiblesPara($this->enDestino)->pluck('id')->all())->toBe([$res->id]);
    expect($this->circuito->enviar($res->fresh(), $this->otra->id, 'conocimiento', null, $this->enDespacho)->estado)->toBe('enviado');
});

test('un número no se repite aunque dos guardados pasen la validación a la vez', function () {
    resolucionCircuito($this->despacho, ['numero_resolucion' => '300/2026']);

    expect(fn () => Numeracion::reservar('300/26', null, null, fn () => 'guardado'))->toThrow(DomainException::class, '300/26')
        ->and(Numeracion::reservar('301/2026', null, null, fn () => 'guardado'))->toBe('guardado')
        // Sin cambiar el número (aunque sea viejo o repetido) no se vuelve a mirar.
        ->and(Numeracion::reservar('300/2026', 99, '300/2026', fn () => 'guardado'))->toBe('guardado');
});

test('a numerar: no se cierra sin número, ni la numera otra oficina ni con un número repetido', function () {
    $this->despacho->update(['numera_resoluciones' => true]);
    resolucionCircuito($this->otra, ['numero_resolucion' => '50/2026']);
    $res = resolucionCircuito($this->destino, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones']);
    $pase = $this->circuito->enviar($res, $this->despacho->id, 'cumplimiento', null, $this->enDestino);

    // Quien solo ve en Despacho la recibe, pero no la puede dar por resuelta sin número (tampoco de una vez).
    $soloVe = usuarioCircuito($this->despacho, ['resolucion_ver']);
    expect(fn () => $this->circuito->aceptarYFinalizar($pase, $soloVe))->toThrow(DomainException::class, 'esperando número')
        ->and($pase->fresh()->estado)->toBe('enviado');
    $this->circuito->aceptar($pase, null, $soloVe);
    expect(fn () => $this->circuito->finalizar($pase->fresh(), $soloVe))->toThrow(DomainException::class, 'esperando número');
    Livewire::actingAs($soloVe)->test(Bandeja::class, ['tab' => 'pendientes'])->assertDontSee('Finalizar')->assertDontSeeHtml('abrirNumerar(');

    expect(fn () => $this->circuito->numerarYDevolver($pase->fresh(), '60/2026', usuarioCircuito($this->otra)))->toThrow(DomainException::class, 'oficina que numera')
        ->and(fn () => $this->circuito->numerarYDevolver($pase->fresh(), '50/2026', $this->enDespacho))->toThrow(DomainException::class, 'Ya hay una resolución');

    $this->circuito->numerarYDevolver($pase->fresh(), '60/2026', $this->enDespacho);
    expect($res->fresh()->numero_resolucion)->toBe('60/2026')->and($pase->fresh()->finalizado_at)->not->toBeNull();
});

test('a numerar una personalizada: el número queda en los datos y la dueña ve el aviso hasta corregir el texto', function () {
    $this->despacho->update(['numera_resoluciones' => true]);
    $res = resolucionCircuito($this->destino, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones', 'datos' => ['personalizado' => true]]);
    $pase = $this->circuito->enviar($res, $this->despacho->id, 'cumplimiento', null, $this->enDestino);
    $this->circuito->numerarYDevolver($pase, '61/2026', $this->enDespacho);

    expect($res->fresh()->numero_falta_en_texto_at)->not->toBeNull();
    Livewire::actingAs($this->enDestino)->test(Resoluciones::class)
        ->assertSee('Falta el número 61/2026 en el texto')->assertSee('Ya lo corregí')
        ->call('quitarAvisoNumero', $res->id)
        ->assertDontSee('Falta el número 61/2026 en el texto');
    expect($res->fresh()->numero_falta_en_texto_at)->toBeNull();

    // Despacho (no es la dueña) no ve el aviso ni lo puede quitar.
    $res->forceFill(['numero_falta_en_texto_at' => now()])->save();
    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('quitarAvisoNumero', $res->id)->assertForbidden();

    // De plantilla completa el documento se arma con el número: sin aviso.
    $plantilla = resolucionCircuito($this->destino, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones', 'datos' => ['campos' => ['num_exp' => '100/440-2026']]]);
    $pase = $this->circuito->enviar($plantilla, $this->despacho->id, 'cumplimiento', null, $this->enDestino);
    $this->circuito->numerarYDevolver($pase, '62/2026', $this->enDespacho);
    expect($plantilla->fresh())->numero_falta_en_texto_at->toBeNull()
        ->and($plantilla->fresh()->datos['campos']['num_res'])->toBe('62/2026');
});

test('editar resolución sin número sugiere el siguiente disponible solo si la oficina numera', function () {
    $this->despacho->update(['numera_resoluciones' => true]);
    resolucionCircuito($this->otra, ['numero_resolucion' => '50/2026', 'fecha' => '2026-10-20']);
    $sinNumDespacho = resolucionCircuito($this->despacho, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones', 'fecha' => '2026-10-20']);
    $sinNumDestino = resolucionCircuito($this->destino, ['numero_resolucion' => null, 'tipo' => 'Cancelaciones', 'fecha' => '2026-10-20']);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)
        ->call('cargarResolucion', $sinNumDespacho->id)
        ->assertSee('Usar el siguiente disponible')
        ->assertSee('51/2026')
        ->call('usarNumeroSugerido')
        ->assertSet('resolucionForm.numero_resolucion', '51/2026')
        ->call('guardarEdicion')
        ->assertHasNoErrors();

    expect($sinNumDespacho->fresh()->numero_resolucion)->toBe('51/2026');

    Livewire::actingAs($this->enDestino)->test(Resoluciones::class)
        ->call('cargarResolucion', $sinNumDestino->id)
        ->assertDontSee('Usar el siguiente disponible');
});

test('desde la hoja de la resolución: rechazar exige motivo y devuelve la resolución al origen', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))
        ->assertOk()
        ->assertSee('Rechazar')
        ->assertSee('name="motivo"', false);

    // Motivo muy corto: avisa sin cambiar el estado.
    $this->actingAs($this->enDestino)->post(route('resoluciones.pase', [$res, 'rechazar']), ['motivo' => 'abc'])
        ->assertRedirect(route('resoluciones.imprimir', $res))
        ->assertSessionHas('pase_error');
    expect($pase->fresh()->estado)->toBe('enviado');

    // Sin permiso: 403.
    $sinPermiso = usuarioCircuito($this->destino, []);
    $this->actingAs($sinPermiso)->post(route('resoluciones.pase', [$res, 'rechazar']), ['motivo' => 'Motivo válido'])
        ->assertForbidden();

    // Con solo resolucion_ver en destino: rechaza con motivo y vuelve a la bandeja.
    $soloVer = usuarioCircuito($this->destino, ['resolucion_ver']);
    $this->actingAs($soloVer)->post(route('resoluciones.pase', [$res, 'rechazar']), ['motivo' => 'Falta firma del interventor'])
        ->assertRedirect(route('resoluciones.bandeja'))
        ->assertSessionHas('pase_ok');

    expect($pase->fresh())
        ->estado->toBe('rechazado')
        ->observacion_recepcion->toBe('Falta firma del interventor')
        ->usuario_recibe_id->toBe($soloVer->id);

    // Si ya fue aceptada (pendiente), no ofrece rechazar desde la hoja.
    $pase2 = $this->circuito->enviar($res->fresh(), $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $this->circuito->aceptar($pase2, null, $this->enDestino);
    $this->actingAs($this->enDestino)->get(route('resoluciones.imprimir', $res))
        ->assertOk()
        ->assertDontSee('Confirmar rechazo');
});
