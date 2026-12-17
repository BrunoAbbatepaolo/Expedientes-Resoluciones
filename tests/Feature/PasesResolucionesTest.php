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

test('con una oficina numeradora marcada, solo ella asigna números; se marca desde Oficinas y numera una sola', function () {
    $admin = User::factory()->create();
    Permiso::create(['user_id' => $admin->id, 'nombre' => 'lista_usuario_editar']);
    Permiso::create(['user_id' => $admin->id, 'nombre' => 'lista_usuario_ver']);

    Livewire::actingAs($admin)->test(Oficinas::class)->call('alternarNumeradora', $this->destino->id)->call('alternarNumeradora', $this->despacho->id);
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
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);

    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('confirmarBorrado', $res->id)->call('borrar');
    expect($res->fresh()->trashed())->toBeFalse();

    $this->circuito->cancelar($pase, $this->enDespacho);
    Livewire::actingAs($this->enDespacho)->test(Resoluciones::class)->call('confirmarBorrado', $res->id)->call('borrar');
    expect(Resolucion::withTrashed()->find($res->id)->trashed())->toBeTrue();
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

test('desde la hoja: ni otra oficina ni la que la envió mueven el pase llamando a la ruta directo', function () {
    $res = resolucionCircuito($this->despacho);
    $pase = $this->circuito->enviar($res, $this->destino->id, 'cumplimiento', null, $this->enDespacho);
    $enOtra = usuarioCircuito($this->otra);

    foreach (['recibir', 'resolver', 'recibir-resolver'] as $accion) {
        // Una tercera oficina, aun con permisos de resoluciones, no ve la resolución.
        $this->actingAs($enOtra)->post(route('resoluciones.pase', [$res, $accion]))->assertForbidden();
        // La oficina que la envió la ve, pero el pase no es para ella.
        $this->actingAs($this->enDespacho)->post(route('resoluciones.pase', [$res, $accion]))
            ->assertSessionHas('pase_error')->assertSessionMissing('pase_ok');
    }

    expect($pase->fresh())->estado->toBe('enviado')->usuario_recibe_id->toBeNull()->finalizado_at->toBeNull();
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
