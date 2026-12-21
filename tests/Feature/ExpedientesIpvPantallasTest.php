<?php

use App\Livewire\ConsultaIpv;
use App\Livewire\Detalles;
use App\Livewire\Expedientes;
use App\Livewire\FichaIpv;
use App\Livewire\SeguirExpediente;
use App\Models\Expediente;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Seguimiento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

beforeEach(function () {
    MitivFalso::crear();
    $this->legal = MitivFalso::oficina('DIRECCION AREA LEGAL');

    $this->oficina = Oficina::factory()->create();
    $this->user = User::factory()->create();
    Permiso::setOficinaAsignada($this->user->id, $this->oficina->id);
    foreach (['expediente_ver', 'expediente_editar'] as $p) {
        Permiso::create(['user_id' => $this->user->id, 'nombre' => $p]);
    }
});

test('la consulta IPV lista y filtra expedientes', function () {
    MitivFalso::expediente('100/440-2025', 'GARCIA, ANA', [[$this->legal, now()->subDays(3)->format('Y-m-d H:i')]]);
    MitivFalso::expediente('200/440-2025', 'LOPEZ, PEDRO');

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(ConsultaIpv::class)
        ->assertSee('100/440-2025')
        ->assertSee('DIRECCION AREA LEGAL')
        ->assertSee('3 días')
        ->set('texto', 'lopez')
        ->assertSee('200/440-2025')
        ->assertDontSee('100/440-2025');
});

test('la consulta IPV requiere permiso expediente_ver', function () {
    Livewire::withoutLazyLoading()->actingAs(User::factory()->create())
        ->test(ConsultaIpv::class)
        ->assertForbidden();
});

test('si el sistema IPV no responde se muestra un aviso', function () {
    Schema::connection('pgsql_mitiv')->drop('expedientes');

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(ConsultaIpv::class)
        ->assertSee('No se pudo consultar el sistema de expedientes del IPV');
});

test('la ficha muestra ubicación actual y recorrido', function () {
    $id = MitivFalso::expediente('10/440-2026', 'GARCIA, ANA', [
        [MitivFalso::oficina('MESA DE ENTRADAS'), '2026-09-01 09:00'],
        [$this->legal, '2026-09-11 09:00'],
    ]);

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(FichaIpv::class, ['id' => $id])
        ->assertSee('10/440-2026')
        ->assertSee('MESA DE ENTRADAS')
        ->assertSee('Actual')
        ->assertSee('Registrar en mi oficina');
});

test('la página de impresión muestra carátula e historial', function () {
    $id = MitivFalso::expediente('10/440-2026', 'GARCIA, ANA', [[$this->legal, '2026-09-11 09:00']]);

    $this->actingAs($this->user)
        ->get(route('expedientes.ipv.imprimir', $id))
        ->assertOk()
        ->assertSee('Expediente N° 10/440-2026')
        ->assertSee('DIRECCION AREA LEGAL');
});

test('seguir y dejar de seguir un expediente', function () {
    MitivFalso::expediente('10/440-2026', 'A', [[$this->legal, '2026-09-11 09:00']]);

    $c = Livewire::actingAs($this->user)->test(SeguirExpediente::class, ['numero' => '10/440-2026'])
        ->call('alternar')
        ->assertSet('siguiendo', true);

    expect(Seguimiento::where('user_id', $this->user->id)->first()->ultimo_pase_visto->format('Y-m-d H:i'))->toBe('2026-09-11 09:00');

    $c->call('alternar')->assertSet('siguiendo', false);
    expect(Seguimiento::count())->toBe(0);
});

test('mi oficina muestra dónde está hoy cada expediente según el IPV', function () {
    MitivFalso::expediente('10/440-2026', 'A', [[$this->legal, now()->subDays(40)->format('Y-m-d H:i')]]);
    Expediente::factory()->create(['num_exp' => '10/440-2026', 'oficina_id' => $this->oficina->id]);

    Livewire::actingAs($this->user)
        ->test(Expedientes::class)
        ->assertSee('DIRECCION AREA LEGAL')
        ->assertSee('40 días')
        ->assertDontSee('Realizar pase');
});

test('el detalle muestra el historial de cambios y el acceso al IPV', function () {
    MitivFalso::expediente('77/440-2026', 'A');
    $this->actingAs($this->user);
    $exp = Expediente::factory()->create(['num_exp' => '77/440-2026', 'asunto' => 'VIEJO', 'oficina_id' => $this->oficina->id]);
    $exp->update(['asunto' => 'NUEVO']);

    Livewire::test(Detalles::class, ['id' => $exp->id])
        ->assertSee('Historial de cambios')
        ->assertSeeInOrder([$this->user->name, 'editó', 'VIEJO', 'NUEVO'])
        ->assertSee('Ver recorrido completo en el IPV');
});

test('los pases internos quedan desactivados del lado del servidor', function () {
    $exp = Expediente::factory()->create(['oficina_id' => $this->oficina->id]);

    Livewire::actingAs($this->user)
        ->test(Expedientes::class)
        ->call('abrirPase', $exp->id)
        ->assertNotFound();
});

test('desde Oficinas la consulta IPV no muestra las pestañas y ofrece volver', function () {
    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(ConsultaIpv::class)
        ->assertDontSee('Volver a Oficinas')
        ->assertSee('Secciones de expedientes');

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->withQueryParams(['oficina' => $this->legal, 'origen' => 'oficinas'])
        ->test(ConsultaIpv::class)
        ->assertSet('oficinaId', $this->legal)
        ->assertSee('Volver a Oficinas')
        ->assertDontSee('Secciones de expedientes');
});

test('consulta IPV: los filtros activos se ven como chips y se quitan; atajos de fecha', function () {
    $this->travelTo('2026-10-20 10:00');

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(ConsultaIpv::class)
        ->assertDontSee('Limpiar todo')
        ->set('oficinaId', $this->legal)
        ->assertSee('Está en: DIRECCION AREA LEGAL')
        ->call('rango', 'mes')
        ->assertSet('desde', '2026-10-01')->assertSet('hasta', '2026-10-20')
        ->assertSee('Iniciado 01/10/2026 – 20/10/2026')
        ->call('quitarFechas')
        ->assertSet('desde', '')->assertDontSee('Iniciado 01/10/2026')
        ->call('limpiar')
        ->assertSet('oficinaId', null)->assertDontSee('Está en: DIRECCION AREA LEGAL');
});

test('mi oficina filtra por fecha_ingreso y resetea la paginación al filtrar', function () {
    $ayer = now()->subDay()->toDateString();
    $hoy = now()->toDateString();

    Expediente::factory()->create([
        'oficina_id' => $this->oficina->id,
        'num_exp' => '888/440-2026',
        'fecha_ingreso' => $ayer,
    ]);

    Livewire::actingAs($this->user)->test(Expedientes::class)
        ->set('filtro.fechaDesde', $ayer)
        ->set('filtro.fechaHasta', $ayer)
        ->assertSee('888/440-2026')
        ->set('filtro.fechaDesde', $hoy)
        ->set('filtro.fechaHasta', $hoy)
        ->assertDontSee('888/440-2026');

    Expediente::factory()->count(12)->create([
        'oficina_id' => $this->oficina->id,
        'fecha_ingreso' => $hoy,
    ]);

    Livewire::actingAs($this->user)->test(Expedientes::class)
        ->call('setPage', 2)
        ->assertSet('paginators.page', 2)
        ->set('filtro.fechaDesde', $hoy)
        ->call('aplicarFiltros')
        ->assertSet('paginators.page', 1);
});

test('al cargar un expediente avisa si no lo encuentra y normaliza guiones al buscar', function () {
    DB::connection('pgsql_mitiv')->statement(
        'create view vista_expedientes as select e.id, e.numero, e.asunto, e.folio, e.fecha, c.nombre as causante, null as oficina from expedientes e join causantes c on c.id = e.causante_id'
    );
    MitivFalso::expediente('1234/440-2026', 'GARCIA, ANA');

    Livewire::actingAs($this->user)->test(Expedientes::class)
        ->set('busquedaExp', '9999/440-2026')
        ->call('buscar')
        ->assertHasErrors('busquedaExp')
        ->assertSee('No encontramos el expediente 9999/440-2026. Revisá el número (formato 1234/425-2026).')
        ->set('busquedaExp', '1234-440-2026')
        ->call('buscar')
        ->assertHasNoErrors('busquedaExp')
        ->assertSet('expedienteForm.num_exp', '1234/440-2026');
});

test('la consulta IPV usa el selector de oficinas con buscador y filtra por oficinaId', function () {
    $mesa = MitivFalso::oficina('MESA DE ENTRADAS');
    MitivFalso::expediente('100/440-2026', 'GARCIA, ANA', [[$this->legal, '2026-09-10 10:00']]);
    MitivFalso::expediente('200/440-2026', 'LOPEZ, PEDRO', [[$mesa, '2026-09-10 10:00']]);

    Livewire::withoutLazyLoading()->actingAs($this->user)
        ->test(ConsultaIpv::class)
        ->assertSeeHtml('role="combobox"')
        ->assertSeeHtml('aria-autocomplete="list"')
        ->assertSeeHtml("modelo: 'oficinaId'")
        ->assertSeeHtml('this.$wire.set(this.modelo, opcion.id)')
        ->set('oficinaId', $this->legal)
        ->assertSee('100/440-2026')
        ->assertDontSee('200/440-2026')
        ->set('oficinaId', null)
        ->assertSee('200/440-2026');
});
