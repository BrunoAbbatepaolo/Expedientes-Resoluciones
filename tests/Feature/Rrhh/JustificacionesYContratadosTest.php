<?php

use App\Enums\EstadoDia;
use App\Livewire\Rrhh\Asistencia;
use App\Livewire\Rrhh\FichaEmpleado;
use App\Livewire\Rrhh\MiRrhh;
use App\Models\Permiso;
use App\Models\RrhhCompensacionHoras;
use App\Models\RrhhJustificacion;
use App\Models\RrhhVacacionOtorgada;
use App\Models\User;
use App\Services\Rrhh\AlcanceFactory;
use App\Services\Rrhh\Contracts\Asistencias;
use App\Services\Rrhh\Contracts\Licencias;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

function alcanceJustificaciones(User $u)
{
    app()->forgetScopedInstances();

    return app(AlcanceFactory::class)->para($u);
}

function usuarioRrhh(array $permisos, ?string $legajo = null): User
{
    $u = User::factory()->create(['legajo' => $legajo]);
    foreach ($permisos as $p) {
        Permiso::create(['user_id' => $u->id, 'nombre' => $p]);
    }

    return $u;
}

/** El día del empleado según el cálculo de asistencia (lo que ven Mi RRHH, la ficha y la grilla). */
function diaCalculado(User $quien, int $empleado, string $fecha)
{
    $f = CarbonImmutable::parse($fecha);

    return collect(app(Asistencias::class)->mes(alcanceJustificaciones($quien), $empleado, $f->year, $f->month))
        ->first(fn ($d) => $d->fecha->isSameDay($f));
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00'));
    MitivFalso::crear();
    $this->oficina = MitivFalso::oficinaRrhh('DPTO. COMPUTOS');
    $this->ana = MitivFalso::empleadoRrhh(['legajo' => 777, 'card_id' => 777, 'oficina_id' => $this->oficina, 'apellido' => 'GOMEZ', 'nombre' => 'ANA', 'fecha_ingreso' => '2015-01-01']);
    MitivFalso::horarioSemana($this->ana, '08:00', '14:00');
    $this->usuarioAna = User::factory()->create(['legajo' => '777']);
});

test('Mi RRHH: 3 llegadas tarde en el mes suman una falta y los datos personales salen ocultos con el ojo', function () {
    foreach (['2026-10-05', '2026-10-06', '2026-10-07'] as $dia) {
        MitivFalso::fichada(777, "$dia 08:15");
        MitivFalso::fichada(777, "$dia 14:02");
    }

    Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)
        ->assertSee('3 llegadas tarde')->assertSee('= 1 falta (cada 3)')
        ->assertSee('Mostrar')
        ->assertSeeHtml('••••••');
});

test('sin el flag no aparece nada para justificar ni se consultan las tablas', function () {
    MitivFalso::fichada(777, '2026-10-13 08:00');

    Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)->assertDontSee('Faltas para justificar');
    expect(diaCalculado($this->usuarioAna, $this->ana, '2026-10-13'))->estado->toBe(EstadoDia::Falta);

    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);
    Livewire::actingAs($editor)->test(Asistencia::class)->assertDontSee('Justificaciones');
});

test('ingreso sin egreso: el empleado justifica, RRHH con editar aprueba y el día queda presente', function () {
    config(['sirex.rrhh_justificaciones' => true]);
    MitivFalso::fichada(777, '2026-10-13 08:00'); // entró y no fichó la salida

    expect(diaCalculado($this->usuarioAna, $this->ana, '2026-10-13'))
        ->estado->toBe(EstadoDia::Falta)->justificable->toBeTrue();

    $mi = Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)
        ->assertSee('Faltas para justificar')
        ->assertSee('no fichó la salida')
        ->call('abrirJustificacion', '2026-10-13')
        ->set('motivoJustificacion', 'Me olvidé de fichar la salida')
        ->call('justificar')->assertHasNoErrors()
        ->assertSee('En RRHH');

    // No se justifica dos veces ni un día sin falta (sábado).
    $mi->call('abrirJustificacion', '2026-10-13')->set('motivoJustificacion', 'Otra vez')->call('justificar')->assertHasErrors('justificando');
    $mi->call('abrirJustificacion', '2026-10-17')->set('motivoJustificacion', 'Era sábado')->call('justificar')->assertHasErrors('justificando');
    expect(RrhhJustificacion::count())->toBe(1);

    $j = RrhhJustificacion::sole();
    expect($j)->estado->toBe('pendiente')->user_id->toBe($this->usuarioAna->id)
        ->and(diaCalculado($this->usuarioAna, $this->ana, '2026-10-13')->motivo)->toContain('justificación pendiente');

    // Solo ver RRHH: no tiene la vista ni puede resolver.
    $soloVer = usuarioRrhh(['rrhh_ver']);
    Livewire::actingAs($soloVer)->test(Asistencia::class)->assertDontSee('Justificaciones')
        ->call('aprobarJustificacion', $j->id)->assertForbidden();

    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);
    Livewire::actingAs($editor)->withQueryParams(['vista' => 'justificaciones'])->test(Asistencia::class)
        ->assertSee('GOMEZ, ANA')->assertSee('Me olvidé de fichar la salida')
        ->call('aprobarJustificacion', $j->id)->assertHasNoErrors()
        ->assertSee('No hay justificaciones pendientes.');

    expect($j->fresh())->estado->toBe('aprobada')->resuelta_por_user_id->toBe($editor->id)
        ->and(diaCalculado($editor, $this->ana, '2026-10-13'))
        ->estado->toBe(EstadoDia::Presente)
        ->motivo->toBe('Justificada por RRHH: Me olvidé de fichar la salida');

    Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)->assertSee('Aprobada');
});

test('RRHH rechaza con motivo (queda la falta) y nadie resuelve su propia justificación', function () {
    config(['sirex.rrhh_justificaciones' => true]);
    MitivFalso::fichada(777, '2026-10-13 08:00');
    MitivFalso::fichada(777, '2026-10-14 08:00');

    Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)
        ->call('abrirJustificacion', '2026-10-13')->set('motivoJustificacion', 'Salí antes por trámite')->call('justificar')
        ->call('abrirJustificacion', '2026-10-14')->set('motivoJustificacion', 'Problema con el reloj')->call('justificar');
    [$primera, $segunda] = RrhhJustificacion::orderBy('fecha')->get()->all();

    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);
    Livewire::actingAs($editor)->withQueryParams(['vista' => 'justificaciones'])->test(Asistencia::class)
        ->call('abrirRechazo', $primera->id)->set('respuesta', 'no')->call('rechazarJustificacion')->assertHasErrors('respuesta')
        ->set('respuesta', 'No hay constancia del trámite')->call('rechazarJustificacion')->assertHasNoErrors();

    expect($primera->fresh())->estado->toBe('rechazada')->respuesta->toBe('No hay constancia del trámite')
        ->and(diaCalculado($editor, $this->ana, '2026-10-13')->estado)->toBe(EstadoDia::Falta);
    Livewire::actingAs($this->usuarioAna)->test(MiRrhh::class)->assertSee('Rechazada')->assertSee('RRHH: No hay constancia del trámite');

    // Ana también es editora de RRHH: no puede aprobarse a sí misma.
    Permiso::create(['user_id' => $this->usuarioAna->id, 'nombre' => 'rrhh_ver']);
    Permiso::create(['user_id' => $this->usuarioAna->id, 'nombre' => 'rrhh_editar']);
    app()->forgetScopedInstances(); // el alcance se memoriza por pedido
    Livewire::actingAs($this->usuarioAna->fresh())->test(Asistencia::class)
        ->call('aprobarJustificacion', $segunda->id)->assertHasErrors('respuesta');
    expect($segunda->fresh()->estado)->toBe('pendiente');
});

test('contratados: sin días otorgados no tienen vacaciones; RRHH con editar los otorga por resolución', function () {
    config(['sirex.rrhh_justificaciones' => true]);
    $juan = MitivFalso::empleadoRrhh(['legajo' => 888, 'oficina_id' => $this->oficina, 'apellido' => 'LOPEZ', 'situacion_laboral_id' => 4, 'fecha_ingreso' => '2015-01-01']);
    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);
    $vacaciones = fn (int $id) => app(Licencias::class)->vacaciones(alcanceJustificaciones($editor), $id);

    expect($vacaciones($juan))->contratado->toBeTrue()->corresponden->toBe(0)
        ->and($vacaciones($this->ana))->contratado->toBeFalse()->corresponden->toBe(30); // planta: por antigüedad, igual que antes

    Livewire::actingAs($editor)->test(FichaEmpleado::class, ['empleado' => $juan])
        ->set('pestania', 'licencias')
        ->assertSee('Otorgar días por resolución')
        ->set('otorgar.dias', 10)->call('otorgarVacaciones')->assertHasErrors('otorgar.resolucion')
        ->set('otorgar.resolucion', '1234/2026')->call('otorgarVacaciones')->assertHasNoErrors()
        ->assertSee('10 días · Res. 1234/2026');

    expect(RrhhVacacionOtorgada::sole())->periodo->toBe(2025)->dias->toBe(10)->user_id->toBe($editor->id)
        ->and($vacaciones($juan))->corresponden->toBe(10)->pendientes->toBe(10);

    // Sin editar ve la ficha pero no carga; a la planta permanente no se le otorgan días.
    $soloVer = usuarioRrhh(['rrhh_ver']);
    Livewire::actingAs($soloVer)->test(FichaEmpleado::class, ['empleado' => $juan])
        ->set('pestania', 'licencias')->assertDontSee('Otorgar días por resolución')
        ->set('otorgar.dias', 5)->set('otorgar.resolucion', 'x')->call('otorgarVacaciones')->assertForbidden();
    Livewire::actingAs($editor)->test(FichaEmpleado::class, ['empleado' => $this->ana])
        ->set('pestania', 'licencias')->assertDontSee('Otorgar días por resolución');
});

test('sin el flag los contratados siguen calculándose como siempre', function () {
    $juan = MitivFalso::empleadoRrhh(['legajo' => 889, 'oficina_id' => $this->oficina, 'situacion_laboral_id' => 2, 'fecha_ingreso' => '2015-01-01']);
    $v = app(Licencias::class)->vacaciones(alcanceJustificaciones(usuarioRrhh(['rrhh_ver'])), $juan);

    expect($v)->contratado->toBeFalse()->corresponden->toBe(30);
});

test('la tabla de justificaciones no se toca en mitiv', function () {
    expect(DB::connection('pgsql_mitiv')->getSchemaBuilder()->hasTable('rrhh_justificaciones'))->toBeFalse();
});

test('horas devueltas: un contratado junta las horas después de su horario y RRHH compensa una falta del mismo mes', function () {
    config(['sirex.rrhh_justificaciones' => true]);
    $juan = MitivFalso::empleadoRrhh(['legajo' => 888, 'card_id' => 888, 'oficina_id' => $this->oficina, 'apellido' => 'LOPEZ', 'situacion_laboral_id' => 4, 'fecha_ingreso' => '2015-01-01']);
    MitivFalso::horarioSemana($juan, '08:00', '14:00');
    foreach (['2026-10-02' => '14:50', '2026-10-05' => '17:30', '2026-10-06' => '16:00', '2026-10-07' => '15:10'] as $dia => $salida) {
        MitivFalso::fichada(888, "$dia 08:00");
        MitivFalso::fichada(888, "$dia $salida");
    }
    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);

    // Horas enteras: lunes 3 h 30 min cuenta 2 h (tope), martes 2 h, miércoles 1 h 10 min cuenta 1 h; los 50 min del viernes no llegan a 1 h.
    expect(diaCalculado($editor, $juan, '2026-10-05')->minutosExtra)->toBe(210);
    $ficha = Livewire::actingAs($editor)->test(FichaEmpleado::class, ['empleado' => $juan])->set('pestania', 'asistencia')
        ->assertSee('Horas devueltas del mes')->assertSeeHtml('<strong class="tabular-nums">5 h</strong>')
        ->assertSee('Compensar con horas devueltas');

    $ficha->call('compensarFalta', '2026-10-08');
    expect(diaCalculado($editor, $juan, '2026-10-08'))
        ->estado->toBe(EstadoDia::Justificado)->motivo->toBe('Compensada con 5 h devueltas');
    $ficha->assertSeeHtml('<strong class="tabular-nums">0 min</strong>');

    // No alcanza para otra; las horas de octubre no sirven para noviembre ni para un día sin falta.
    $ficha->call('compensarFalta', '2026-10-09');
    expect(diaCalculado($editor, $juan, '2026-10-09')->estado)->toBe(EstadoDia::Falta)
        ->and(RrhhCompensacionHoras::count())->toBe(1);

    // Se puede deshacer: vuelve a ser falta.
    $ficha->call('quitarCompensacion', RrhhCompensacionHoras::sole()->id);
    expect(diaCalculado($editor, $juan, '2026-10-08')->estado)->toBe(EstadoDia::Falta);
});

test('horas devueltas: solo contratados y solo RRHH con editar', function () {
    config(['sirex.rrhh_justificaciones' => true]);
    MitivFalso::fichada(777, '2026-10-05 08:00');
    MitivFalso::fichada(777, '2026-10-05 20:00');
    $editor = usuarioRrhh(['rrhh_ver', 'rrhh_editar']);

    // Planta permanente: no se muestra ni se compensa.
    Livewire::actingAs($editor)->test(FichaEmpleado::class, ['empleado' => $this->ana])->set('pestania', 'asistencia')
        ->assertDontSee('Horas devueltas del mes')
        ->call('compensarFalta', '2026-10-06');
    expect(RrhhCompensacionHoras::count())->toBe(0);

    $juan = MitivFalso::empleadoRrhh(['legajo' => 890, 'card_id' => 890, 'oficina_id' => $this->oficina, 'situacion_laboral_id' => 4, 'fecha_ingreso' => '2015-01-01']);
    MitivFalso::horarioSemana($juan, '08:00', '14:00');
    Livewire::actingAs(usuarioRrhh(['rrhh_ver']))->test(FichaEmpleado::class, ['empleado' => $juan])->set('pestania', 'asistencia')
        ->assertSee('Horas devueltas del mes')->assertDontSee('Compensar con horas devueltas')
        ->call('compensarFalta', '2026-10-06')->assertForbidden();
});
