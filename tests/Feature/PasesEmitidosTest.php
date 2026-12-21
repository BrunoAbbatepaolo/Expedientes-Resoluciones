<?php

use App\Livewire\ConsultaIpv;
use App\Livewire\PasesEmitidos;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\User;
use App\Services\ExpedientesIpv;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

beforeEach(function () {
    MitivFalso::crear();
    $this->mesa = MitivFalso::oficina('MESA DE ENTRADAS');
    $this->legal = MitivFalso::oficina('DIRECCION AREA LEGAL');
    $this->conta = MitivFalso::oficina('CONTADURIA');
    $this->servicio = app(ExpedientesIpv::class);

    $this->user = User::factory()->create();
    Permiso::create(['user_id' => $this->user->id, 'nombre' => 'expediente_ver']);
    Permiso::create(['user_id' => $this->user->id, 'nombre' => 'exportar_listados']);
});

test('lista los pases que salieron de la oficina, con destino, y no cuenta el alta', function () {
    $emp = MitivFalso::empleado(['apellido' => 'GOMEZ', 'nombre' => 'LAURA']);
    // Alta en MESA (sin origen) → pasa a LEGAL el 10/09 → pasa a CONTADURIA el 20/09.
    $id = MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-09-05 09:00'], [$this->legal, '2026-09-10 10:00'], [$this->conta, '2026-09-20 11:00']]);
    DB::connection('pgsql_mitiv')->table('expediente_pases')->where('expediente_id', $id)->where('oficina_id', $this->conta)->update(['empleado_id' => $emp]);

    $r = $this->servicio->pasesEmitidos($this->legal, '2026-09-01', '2026-09-30');

    expect($r['filas'])->toHaveCount(1)
        ->and($r['filas'][0]->origen)->toBe('DIRECCION AREA LEGAL')
        ->and($r['filas'][0]->destino)->toBe('CONTADURIA')
        ->and($r['filas'][0]->apellido)->toBe('GOMEZ');

    // Sin filtrar la oficina de origen salen los dos pases con origen (MESA→LEGAL y LEGAL→CONTADURIA), no el alta.
    expect($this->servicio->pasesEmitidos(null, '2026-09-01', '2026-09-30')['filas'])->toHaveCount(2);
});

test('el origen es la oficina del pase anterior por fecha, aunque los pases se hayan cargado fuera de orden', function () {
    // Caso real (5191/440-2026): un pase se cargó después con fecha atrasada. Por fecha el recorrido es
    // MESA (01/09) → CONTADURIA (05/09, cargado último) → LEGAL (12/09) → CONTADURIA (13/09).
    // Por orden de carga el pase del 13/09 "venía" de CONTADURIA y no salía en la planilla de LEGAL.
    $id = MitivFalso::expediente('5191/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-09-01 09:00'], [$this->legal, '2026-09-12 09:00'], [$this->conta, '2026-09-13 09:00']]);
    DB::connection('pgsql_mitiv')->table('expediente_pases')->insert(
        ['expediente_id' => $id, 'oficina_id' => $this->conta, 'fecha_hora' => '2026-09-05 09:00', 'habilitado' => true],
    );

    $deLegal = $this->servicio->pasesEmitidos($this->legal, '2026-09-01', '2026-09-30')['filas'];
    expect($deLegal)->toHaveCount(1)
        ->and($deLegal[0]->destino)->toBe('CONTADURIA')
        ->and(substr((string) $deLegal[0]->fecha_hora, 0, 10))->toBe('2026-09-13');

    expect($this->servicio->pasesEmitidos($this->mesa, '2026-09-01', '2026-09-30')['filas']->pluck('destino')->all())
        ->toBe(['CONTADURIA'])
        ->and($this->servicio->pasesEmitidos($this->conta, '2026-09-01', '2026-09-30')['filas']->pluck('destino')->all())
        ->toBe(['DIRECCION AREA LEGAL']);
});

test('respeta el período, incluido el último día', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-08-01 09:00'], [$this->legal, '2026-09-30 23:30']]);
    MitivFalso::expediente('2/440-2026', 'LOPEZ, PEDRO', [[$this->mesa, '2026-08-01 09:00'], [$this->legal, '2026-08-15 09:00']]);

    expect($this->servicio->pasesEmitidos(null, '2026-09-30', '2026-09-30')['filas'])->toHaveCount(1);
});

test('la pantalla muestra los pases y exige expediente_ver', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, now()->format('Y-m-d').' 00:01'], [$this->legal, now()->format('Y-m-d').' 00:02']]);

    Livewire::actingAs($this->user)->test(PasesEmitidos::class)
        ->assertSee('1/440-2026')->assertSee('MESA DE ENTRADAS')->assertSee('DIRECCION AREA LEGAL');

    $sin = User::factory()->create();
    $this->actingAs($sin)->get(route('expedientes.ipv.pases'))->assertForbidden();
});

test('sin filtros abre como la planilla del día de la oficina activa', function () {
    $oficina = Oficina::factory()->create(['nombre' => 'LEGAL', 'mitiv_oficina_id' => $this->legal]);
    Permiso::setOficinaAsignada($this->user->id, $oficina->id);

    Livewire::actingAs($this->user)->test(PasesEmitidos::class)
        ->assertSet('origenId', $this->legal)
        ->assertSet('desde', now()->toDateString())
        ->assertSet('hasta', now()->toDateString());
});

test('la planilla se puede acotar por hora dentro del mismo día', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-09-10 07:00'], [$this->legal, '2026-09-10 08:30']]);
    MitivFalso::expediente('2/440-2026', 'LOPEZ, PEDRO', [[$this->mesa, '2026-09-10 07:00'], [$this->legal, '2026-09-10 11:15']]);

    $filas = $this->servicio->pasesEmitidos($this->mesa, '2026-09-10', '2026-09-10', '08:00', '09:00')['filas'];
    expect($filas->pluck('numero')->all())->toBe(['1/440-2026'])
        ->and($this->servicio->pasesEmitidos($this->mesa, '2026-09-10', '2026-09-10', '11:00', '11:15')['filas']->pluck('numero')->all())->toBe(['2/440-2026']);

    $q = ['origen' => $this->mesa, 'desde' => '2026-09-10', 'hasta' => '2026-09-10'];
    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q + ['hora_desde' => '08:00', 'hora_hasta' => '09:00']))
        ->assertOk()->assertSee('10/09/2026 de 08:00 a 09:00 hs')->assertSee('1/440-2026')->assertDontSee('2/440-2026');
    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q + ['hora_desde' => '10:00', 'hora_hasta' => '09:00']))->assertStatus(422);
    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q + ['hora_desde' => '25:00']))->assertStatus(422);
});

test('Expedientes IPV ofrece "Imprimir pases" con la oficina activa elegida a quien puede ver expedientes', function () {
    $oficina = Oficina::factory()->create(['nombre' => 'LEGAL', 'mitiv_oficina_id' => $this->legal]);
    Permiso::setOficinaAsignada($this->user->id, $oficina->id);

    Livewire::withoutLazyLoading()->actingAs($this->user)->test(ConsultaIpv::class)
        ->assertSee('Imprimir pases')
        ->assertSeeHtml('<option value="'.$this->legal.'" selected>')
        ->assertSeeHtml('name="hora_desde"');

    $soloVer = User::factory()->create();
    Permiso::create(['user_id' => $soloVer->id, 'nombre' => 'expediente_ver']);
    Livewire::withoutLazyLoading()->actingAs($soloVer)->test(ConsultaIpv::class)->assertSee('Imprimir pases');
});

test('el CSV baja con cabecera y datos, y la impresión sale en A4', function () {
    MitivFalso::expediente('1/440-2026', '=CMD|calc', [[$this->mesa, '2026-09-05 09:00'], [$this->legal, '2026-09-10 10:00']]);
    $q = ['desde' => '2026-09-01', 'hasta' => '2026-09-30'];

    $csv = $this->actingAs($this->user)->get(route('expedientes.ipv.pases.csv', $q))->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBFFecha;Expediente")->toContain('1/440-2026')->toContain("'=CMD|calc")->not->toContain(';=CMD');

    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q + ['origen' => $this->mesa]))
        ->assertOk()->assertSee('Pases emitidos')->assertSee('1/440-2026')
        ->assertSeeInOrder(['Origen', 'Fecha', 'Hora', 'Nro. expediente', 'Asunto', 'Destino', 'Realizado por', 'Área', 'Firma']);

    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.csv', ['desde' => 'x', 'hasta' => 'y']))->assertStatus(422);
    $this->actingAs($this->user)->get(route('expedientes.ipv.pases.csv', $q + ['origen' => 99999]))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('expedientes.ipv.pases.csv', $q))->assertForbidden();
});

test('Ingresos a oficina también se imprime', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-09-05 09:00'], [$this->legal, '2026-09-10 10:00']]);

    $this->actingAs($this->user)->get(route('expedientes.ipv.ingresos.imprimir', ['oficina' => $this->legal, 'desde' => '2026-09-01', 'hasta' => '2026-09-30']))
        ->assertOk()->assertSee('Ingresos a oficina')->assertSee('1/440-2026')->assertSee('DIRECCION AREA LEGAL');

    $this->actingAs(User::factory()->create())->get(route('expedientes.ipv.ingresos.imprimir', ['oficina' => $this->legal, 'desde' => '2026-09-01', 'hasta' => '2026-09-30']))->assertForbidden();
});

test('sin exportar_listados puede ver e imprimir pases emitidos, pero el CSV se rechaza', function () {
    $dia = now()->startOfMonth()->addDay()->format('Y-m-d');
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, $dia.' 09:00'], [$this->legal, $dia.' 10:00']]);
    $soloVer = User::factory()->create();
    Permiso::create(['user_id' => $soloVer->id, 'nombre' => 'expediente_ver']);

    Livewire::actingAs($soloVer)->test(PasesEmitidos::class)
        ->set('desde', $dia)
        ->set('hasta', $dia)
        ->assertOk()
        ->assertSee('Imprimir')
        ->assertDontSee('expedientes/ipv/pases-emitidos/csv', false);
    $this->actingAs($soloVer)->get(route('expedientes.ipv.pases.imprimir', ['desde' => $dia, 'hasta' => $dia]))->assertOk();
    $this->actingAs($soloVer)->get(route('expedientes.ipv.pases.csv', ['desde' => $dia, 'hasta' => $dia]))->assertForbidden();
});

test('usa el selector de oficinas con buscador ligado a origenId', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, now()->format('Y-m-d').' 00:01'], [$this->legal, now()->format('Y-m-d').' 00:02']]);

    Livewire::actingAs($this->user)->test(PasesEmitidos::class)
        ->assertSeeHtml('role="combobox"')
        ->assertSeeHtml('aria-autocomplete="list"')
        ->assertSeeHtml("modelo: 'origenId'")
        ->assertSeeHtml('this.$wire.set(this.modelo, opcion.id)')
        ->assertSee('MESA DE ENTRADAS')
        ->set('origenId', $this->mesa)
        ->assertSee('1/440-2026')
        ->set('origenId', $this->legal)
        ->assertDontSee('1/440-2026');
});

test('la planilla de pases permite una hoja por oficina destino de forma opcional', function () {
    MitivFalso::expediente('1/440-2026', 'GARCIA, ANA', [[$this->mesa, '2026-09-10 08:00'], [$this->legal, '2026-09-10 09:00']]);
    MitivFalso::expediente('2/440-2026', 'LOPEZ, PEDRO', [[$this->mesa, '2026-09-10 08:00'], [$this->conta, '2026-09-10 10:00']]);

    $q = ['origen' => $this->mesa, 'desde' => '2026-09-10', 'hasta' => '2026-09-10'];

    $normal = $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q))
        ->assertOk()
        ->assertSee('1/440-2026')
        ->assertSee('2/440-2026')
        ->assertDontSee('grupo-destino', false);
    expect(substr_count($normal->getContent(), 'class="planilla"'))->toBe(1);

    $separada = $this->actingAs($this->user)->get(route('expedientes.ipv.pases.imprimir', $q + ['por_destino' => 1]))
        ->assertOk()
        ->assertSee('Destino: CONTADURIA')
        ->assertSee('Destino: DIRECCION AREA LEGAL')
        ->assertSee('Recibió (CONTADURIA)')
        ->assertSee('Recibió (DIRECCION AREA LEGAL)');
    expect(substr_count($separada->getContent(), 'class="grupo-destino"'))->toBe(2)
        ->and(substr_count($separada->getContent(), 'class="planilla"'))->toBe(2);

    $htmlModal = Livewire::withoutLazyLoading()->actingAs($this->user)->test(ConsultaIpv::class)
        ->assertSee('Una hoja por oficina destino')
        ->assertSeeHtml('name="por_destino"')
        ->html();
    expect($htmlModal)->not->toMatch('/name="por_destino"[^>]*checked/');

    Livewire::actingAs($this->user)->test(PasesEmitidos::class)
        ->set('desde', '2026-09-10')
        ->set('hasta', '2026-09-10')
        ->assertSet('porDestino', false)
        ->assertSee('Una hoja por oficina destino')
        ->assertDontSee('por_destino=1', false)
        ->set('porDestino', true)
        ->assertSee('por_destino=1', false);
});
