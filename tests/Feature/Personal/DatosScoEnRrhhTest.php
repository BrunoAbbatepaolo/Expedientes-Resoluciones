<?php

use App\Livewire\Rrhh\FichaEmpleado;
use App\Models\Mitiv\Empleado;
use App\Models\Permiso;
use App\Models\PersonalEmpleado;
use App\Models\User;
use App\Services\Personal\Diferencias;
use App\Services\Rrhh\AlcanceFactory;
use App\Services\Rrhh\Contracts\Legajos;
use App\Services\Rrhh\Contracts\Licencias;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00'));
    MitivFalso::crear();
    config(['sirex.personal_modo' => 'consulta']);
    $this->ana = MitivFalso::empleadoRrhh(['apellido' => 'PEÑA', 'nombre' => 'ANA', 'legajo' => 984, 'cuil' => '27-11222333-4', 'domicilio' => 'San Martín 123',
        'fecha_nacimiento' => '1970-01-02', 'fecha_ingreso' => '2004-09-01', 'anio_reconocimiento_provincial' => 2]);
    $this->rrhh = User::factory()->create();
    Permiso::create(['user_id' => $this->rrhh->id, 'nombre' => 'rrhh_ver']);
    $this->alcance = app(AlcanceFactory::class)->para($this->rrhh);
});

function datosSco(int $mitivId, array $datos = []): PersonalEmpleado
{
    return PersonalEmpleado::create($datos + ['situacion' => 'P', 'legajo' => $mitivId, 'estado' => 'activo', 'mitiv_empleado_id' => $mitivId, 'huella' => str_repeat('0', 32)]);
}

test('la ficha muestra los datos del SCO', function () {
    datosSco($this->ana, ['nombre' => 'GOMEZ, ANA MARIA', 'cuil' => '27112223339', 'domicilio' => 'BELGRANO 9', 'fecha_nacimiento' => '1971-02-03', 'fecha_ingreso' => '2018-12-01']);

    Livewire::actingAs($this->rrhh)->test(FichaEmpleado::class, ['empleado' => $this->ana])
        ->assertSee('GOMEZ, ANA MARIA')->assertSee('27112223339')->assertSee('BELGRANO 9')->assertSee('03/02/1971')->assertSee('01/12/2018')
        ->assertDontSee('PEÑA')->assertDontSee('San Martín')->assertDontSee('01/09/2004');
});

test('lo que el SCO no tiene, o solo cambia en la escritura, queda como en mitiv', function () {
    datosSco($this->ana, ['nombre' => 'PENA ANA', 'cuil' => '27112223334', 'domicilio' => 'SAN MARTIN, 123']);

    $e = app(Legajos::class)->ficha($this->alcance, $this->ana)['empleado'];
    expect([$e->nombre_completo, $e->cuil, $e->domicilio, $e->fecha_ingreso->format('Y-m-d'), $e->fecha_nacimiento->format('Y-m-d')])
        ->toBe(['PEÑA, ANA', '27-11222333-4', 'San Martín 123', '2004-09-01', '1970-01-02']);
});

test('separa apellido y nombre del SCO, que vienen juntos', function (string $sco, string $apellido, string $nombre) {
    datosSco($this->ana, ['nombre' => $sco]);

    $e = Empleado::find($this->ana);
    expect([$e->apellido, $e->nombre])->toBe([$apellido, $nombre]);
})->with([
    'con coma' => ['DE LA RUA, ANA', 'DE LA RUA', 'ANA'],
    'mismo apellido' => ['PEÑA ANA MARIA', 'PEÑA', 'ANA MARIA'],
    'mismo nombre' => ['PEÑA RUIZ ANA', 'PEÑA RUIZ', 'ANA'],
    'mismo nombre y otro apellido' => ['DIAZ RUIZ ANA', 'DIAZ RUIZ', 'ANA'],
    'nada igual' => ['DIAZ LUISA INES', 'DIAZ', 'LUISA INES'],
    'una palabra' => ['DIAZ', 'DIAZ', ''],
]);

test('no agrega datos personales a quien los leyó sin permiso para verlos', function () {
    datosSco($this->ana, ['nombre' => 'PEÑA ANA', 'cuil' => '27112223339', 'domicilio' => 'BELGRANO 9', 'fecha_nacimiento' => '1971-02-03', 'fecha_ingreso' => '2018-12-01']);

    expect(Empleado::find($this->ana)->getAttributes())->not->toHaveKeys(['cuil', 'domicilio', 'fecha_nacimiento', 'fecha_ingreso', 'anio_reconocimiento_nacional']);
});

test('activo o pasivo según el SCO, en los listados y en la ficha', function () {
    $luis = MitivFalso::empleadoRrhh(['apellido' => 'DIAZ', 'nombre' => 'LUIS', 'espasivo' => true]);
    $eva = MitivFalso::empleadoRrhh(['apellido' => 'SOSA', 'nombre' => 'EVA']);
    datosSco($this->ana, ['estado' => 'pasivo']);
    datosSco($luis);
    datosSco($luis, ['estado' => 'pasivo']); // volvió a entrar: vale el activo
    $lista = fn (string $estado) => collect(app(Legajos::class)->buscar($this->alcance, ['estado' => $estado])->items())->pluck('espasivo', 'apellido')->all();

    expect($lista('activos'))->toBe(['DIAZ' => false, 'SOSA' => null])
        ->and($lista('pasivos'))->toBe(['PEÑA' => true])
        ->and(Empleado::activos()->pluck('id')->sort()->values()->all())->toBe([$luis, $eva]);
});

test('las vacaciones usan juntos el ingreso y los servicios reconocidos del SCO', function () {
    $dias = fn () => app(Licencias::class)->vacaciones($this->alcance, $this->ana, 2025)->corresponden;
    expect($dias())->toBe(35);

    $sco = datosSco($this->ana, ['fecha_ingreso' => '2018-12-01']);
    expect($dias())->toBe(25); // 7 años; los 2 reconocidos en mitiv no se suman

    $sco->update(['publicos_anios' => 14]);
    expect($dias())->toBe(35);

    $sco->update(['fecha_ingreso' => null]);
    $sco->update(['publicos_anios' => 0]);
    expect($dias())->toBe(35); // sin ingreso en el SCO queda todo lo de mitiv
});

test('los informes de antigüedad y cumpleaños usan los datos del SCO', function () {
    DB::connection('pgsql_mitiv')->table('empleados')->update(['fecha_nacimiento' => null]);
    datosSco($this->ana, ['fecha_ingreso' => '2018-10-20', 'fecha_nacimiento' => '1971-02-03', 'publicos_anios' => 3]);
    $legajos = app(Legajos::class);

    $fila = $legajos->antiguedad($this->alcance, CarbonImmutable::parse('2026-10-20'))->sole();
    expect([$fila->antiguedad_ipv, $fila->antiguedad_total])->toBe(['8 años, 0 meses, 0 días', '11 años, 0 meses, 0 días'])
        ->and($legajos->antiguedad($this->alcance, CarbonImmutable::parse('2010-01-01')))->toHaveCount(0)
        ->and($legajos->cumpleanios($this->alcance, 2)->pluck('dia')->all())->toBe([3])
        ->and($legajos->cumpleanios($this->alcance, 1))->toHaveCount(0);
});

test('se encuentra por el apellido del SCO', function () {
    datosSco($this->ana, ['nombre' => 'GOMEZ ANA']);

    expect(app(Legajos::class)->buscar($this->alcance, ['texto' => 'ana gomez'])->total())->toBe(1)
        ->and(app(Legajos::class)->buscarRapido($this->alcance, 'gomez'))->toHaveCount(1)
        ->and(app(Legajos::class)->buscar($this->alcance, ['texto' => 'gomez luis'])->total())->toBe(0);
});

test('Diferencias sigue comparando con lo que dice mitiv', function () {
    datosSco($this->ana, ['nombre' => 'PEÑA ANA', 'fecha_ingreso' => '2018-12-01', 'estado' => 'activo']);

    expect(app(Diferencias::class)->todas()->map(fn ($d) => [$d->campo, $d->valorSco, $d->valorMitiv])->all())->toBe([['ingreso', '01/12/2018', '01/09/2004']]);
});

test('con Personal apagado queda todo como en mitiv, sin consultar los datos del SCO', function () {
    config(['sirex.personal_modo' => 'apagado']);
    datosSco($this->ana, ['nombre' => 'GOMEZ ANA', 'estado' => 'pasivo', 'fecha_ingreso' => '2018-12-01']);
    DB::connection('mysql_admin')->enableQueryLog();

    expect(app(Legajos::class)->buscar($this->alcance, ['texto' => 'ana'])->items()[0]->nombre_completo)->toBe('PEÑA, ANA')
        ->and(app(Licencias::class)->vacaciones($this->alcance, $this->ana, 2025)->corresponden)->toBe(35)
        ->and(collect(DB::connection('mysql_admin')->getQueryLog())->pluck('query')->implode(' '))->not->toContain('personal_empleados');
});
