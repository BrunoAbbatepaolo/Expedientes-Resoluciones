<?php

use App\Livewire\Rrhh\MiRrhh;
use App\Models\User;
use App\Services\Rrhh\AlcanceFactory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00'));
    MitivFalso::crear();
    $this->oficina = MitivFalso::oficinaRrhh('DPTO. COMPUTOS');
});

test('sin legajo cargado avisa que hay que completarlo', function () {
    $this->actingAs(User::factory()->create(['legajo' => null]))
        ->get(route('rrhh.mio'))
        ->assertOk()
        ->assertSee('no tiene un legajo cargado');
});

test('con un legajo que no existe en el sistema de personal avisa sin romper', function () {
    $this->actingAs(User::factory()->create(['legajo' => '99999']))
        ->get(route('rrhh.mio'))
        ->assertOk()
        ->assertSee('No encontramos tu legajo');
});

test('muestra saldo, faltas del mes, licencias y sus datos', function () {
    $id = MitivFalso::empleadoRrhh(['legajo' => 777, 'card_id' => 777, 'oficina_id' => $this->oficina, 'apellido' => 'GOMEZ', 'enfermedad' => 'asma', 'fecha_ingreso' => '2020-01-01']);
    MitivFalso::horarioSemana($id);
    MitivFalso::inasistencia($id, '2026-10-06', 82);
    MitivFalso::ausencia($id, '2026-10-14', '2026-10-15', 'LIC. ANUAL', 'viaje'); // período 2026: todavía no vigente
    MitivFalso::vacaciones($id, '2026-02-02', '2026-02-06', 2025); // 5 hábiles del período vigente (2025)
    MitivFalso::vacaciones($id, '2025-02-03', '2025-02-07', 2024); // período vencido: no cuenta

    Livewire::actingAs(User::factory()->create(['legajo' => '777']))
        ->test(MiRrhh::class)
        ->assertSee('Vacaciones pendientes (período 2025)')
        ->assertSee('20') // 6 años de antigüedad al cierre de 2025 = 25 días, menos 5
        ->assertSee('de 25')
        ->assertSee('LIC. ANUAL')
        ->assertSee('viaje')
        ->assertSee('AUSENTE')
        ->assertSee('DPTO. COMPUTOS')
        ->assertSee('asma')
        ->assertDontSee('CLAVE-SECRETA')
        ->call('moverMes', -1)
        ->assertSet('mes', '2026-09');
});

test('si el sistema viejo no responde muestra un aviso', function () {
    MitivFalso::empleadoRrhh(['legajo' => 778]);
    $user = User::factory()->create(['legajo' => '778']);
    $this->actingAs($user);
    app(AlcanceFactory::class)->para($user);
    DB::connection('pgsql_mitiv')->getSchemaBuilder()->drop('ausencias');

    Livewire::test(MiRrhh::class)->assertSee('No se pudieron consultar los datos de RRHH');
});

test('el calendario lista los feriados del año', function () {
    MitivFalso::feriado('2026-10-12', 'Día del Respeto a la Diversidad Cultural');

    $this->actingAs(User::factory()->create())
        ->get(route('rrhh.calendario', ['anio' => 2026]))
        ->assertOk()
        ->assertSee('Día del Respeto a la Diversidad Cultural');
});

test('el calendario muestra el próximo feriado con su día, marca el mes actual y pasa a oración lo cargado en mayúsculas', function () {
    $this->travelTo('2026-10-29 10:00');
    MitivFalso::feriado('2026-10-12', 'Día del Respeto a la Diversidad Cultural');
    MitivFalso::feriado('2026-11-23', 'SOBERANIA NACIONAL');

    $this->actingAs(User::factory()->create())
        ->get(route('rrhh.calendario', ['anio' => 2026]))
        ->assertOk()
        ->assertSeeText('Próximo:')
        ->assertSeeText('lunes 23 de noviembre')
        ->assertSeeText('Soberania nacional')
        ->assertSee('aria-current="date"', false)
        ->assertSeeText('(ya pasó)');
});

test('el menú muestra Mi RRHH a quien tiene legajo', function () {
    $this->actingAs(User::factory()->create(['legajo' => '777']))
        ->get(route('dashboard'))
        ->assertSee(route('rrhh.mio'))
        ->assertSee(route('rrhh.calendario'));
});

test('el calendario muestra primero el mes actual en el año en curso y resalta el próximo feriado', function () {
    $this->travelTo('2026-10-10 10:00');
    MitivFalso::feriado('2026-01-01', 'Año Nuevo');
    MitivFalso::feriado('2026-05-25', 'Revolución de Mayo');
    MitivFalso::feriado('2026-10-12', 'Diversidad Cultural');
    MitivFalso::feriado('2026-11-23', 'Soberanía Nacional');

    $this->actingAs(User::factory()->create())
        ->get(route('rrhh.calendario', ['anio' => 2026]))
        ->assertOk()
        ->assertSeeInOrder(['octubre', 'noviembre', 'enero', 'mayo'])
        ->assertSeeHtml('data-proximo="true"');

    MitivFalso::feriado('2027-01-01', 'Año Nuevo 2027');
    MitivFalso::feriado('2027-10-12', 'Diversidad 2027');

    $this->actingAs(User::factory()->create())
        ->get(route('rrhh.calendario', ['anio' => 2027]))
        ->assertOk()
        ->assertSeeInOrder(['enero', 'octubre']);
});

test('Mi RRHH muestra cuánto falta para que las llegadas tarde computen una falta usando la regla configurada', function () {
    $id = MitivFalso::empleadoRrhh(['legajo' => 779, 'card_id' => 779, 'oficina_id' => $this->oficina, 'apellido' => 'PEREZ', 'nombre' => 'JUAN']);
    MitivFalso::horarioSemana($id, '08:00', '14:00');
    $user = User::factory()->create(['legajo' => '779']);

    MitivFalso::fichada(779, '2026-10-05 08:15');
    MitivFalso::fichada(779, '2026-10-05 14:02');
    MitivFalso::fichada(779, '2026-10-06 08:15');
    MitivFalso::fichada(779, '2026-10-06 14:02');

    Livewire::actingAs($user)->test(MiRrhh::class)
        ->assertSee('Llevás 2 de 3 llegadas tarde este mes (cada 3 llegadas tarde computa una falta)');

    config()->set('sirex.rrhh_tardanzas_por_falta', 4);
    Livewire::actingAs($user)->test(MiRrhh::class)
        ->assertSee('Llevás 2 de 4 llegadas tarde este mes (cada 4 llegadas tarde computa una falta)');

    config()->set('sirex.rrhh_tardanzas_por_falta', 3);
    foreach (['2026-10-07', '2026-10-08'] as $dia) {
        MitivFalso::fichada(779, "$dia 08:15");
        MitivFalso::fichada(779, "$dia 14:02");
    }

    Livewire::actingAs($user)->test(MiRrhh::class)
        ->assertSee('4 llegadas tarde')
        ->assertSee('= 1 falta (cada 3)')
        ->assertSee('Llevás 1 de 3 hacia la próxima falta (cada 3 llegadas tarde computa una falta)');
});
