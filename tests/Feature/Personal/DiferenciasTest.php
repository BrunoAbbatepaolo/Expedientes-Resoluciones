<?php

use App\Models\Audit;
use App\Models\PersonalEmpleado;
use App\Models\PersonalRevision;
use App\Models\User;
use App\Services\Personal\Diferencias;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\Support\MitivFalso;

beforeEach(function () {
    MitivFalso::crear();
    $this->mitiv = MitivFalso::empleado(['legajo' => 984, 'apellido' => 'PEÑA', 'nombre' => 'ANA MARIA', 'numero_documento' => '11222333', 'cuil' => '27112223334',
        'fecha_ingreso' => '2004-03-15', 'fecha_nacimiento' => '1970-01-02', 'domicilio' => 'SAN MARTIN 123']);
    $this->usuario = User::factory()->create();
});

/** Legajo del SCO igual al de mitiv, salvo lo que se indique. */
function legajoVinculado(int $mitivId, array $datos = []): PersonalEmpleado
{
    return PersonalEmpleado::create($datos + ['situacion' => 'P', 'legajo' => 984, 'estado' => 'activo', 'nombre' => 'PEÑA ANA MARIA', 'documento' => '11222333',
        'cuil' => '27112223334', 'fecha_ingreso' => '2004-03-15', 'fecha_nacimiento' => '1970-01-02', 'domicilio' => 'SAN MARTIN 123',
        'mitiv_empleado_id' => $mitivId, 'huella' => str_repeat('0', 32)]);
}

function clavesDiferencias(): array
{
    return app(Diferencias::class)->todas()->pluck('clave')->all();
}

test('si todo coincide no hay diferencias, aunque cambien acentos, espacios o signos', function () {
    legajoVinculado($this->mitiv, ['nombre' => 'PENA  ANA MARIA', 'cuil' => '27-11222333-4', 'domicilio' => 'San Martín, 123 Bº Sur']);
    DB::connection('pgsql_mitiv')->table('empleados')->update(['domicilio' => 'SAN MARTIN 123 B° SUR']);
    expect(clavesDiferencias())->toBe([]);
    DB::connection('pgsql_mitiv')->table('empleados')->update(['domicilio' => 'SAN MARTIN 123 B SUR']);

    expect(clavesDiferencias())->toBe([]);
});

test('cada campo distinto es una diferencia con los dos valores', function (string $campo, array $datos, string $sco, string $mitiv) {
    legajoVinculado($this->mitiv, $datos);

    $diferencias = app(Diferencias::class)->todas();

    expect($diferencias)->toHaveCount(1)
        ->and($diferencias[0]->clave)->toBe("P-984-activo:$campo")
        ->and($diferencias[0]->campo)->toBe($campo)
        ->and($diferencias[0]->legajo)->toBe(984)
        ->and($diferencias[0]->mitivEmpleadoId)->toBe($this->mitiv)
        ->and([$diferencias[0]->valorSco, $diferencias[0]->valorMitiv])->toBe([$sco, $mitiv]);
})->with([
    ['ingreso', ['fecha_ingreso' => '2001-05-02'], '02/05/2001', '15/03/2004'],
    ['nacimiento', ['fecha_nacimiento' => '1970-02-01'], '01/02/1970', '02/01/1970'],
    ['nombre', ['nombre' => 'PEÑA ANA'], 'PEÑA ANA', 'PEÑA, ANA MARIA'],
    ['cuil', ['cuil' => '27112223339'], '27112223339', '27112223334'],
    ['domicilio', ['domicilio' => 'BELGRANO 9'], 'BELGRANO 9', 'SAN MARTIN 123'],
]);

test('si el SCO no tiene el dato no hay diferencia; si falta en mitiv, sí', function () {
    legajoVinculado($this->mitiv, ['fecha_ingreso' => null, 'cuil' => null, 'domicilio' => null, 'nombre' => null]);
    DB::connection('pgsql_mitiv')->table('empleados')->update(['fecha_nacimiento' => null]);

    expect(clavesDiferencias())->toBe(['P-984-activo:nacimiento']);
});

test('compara las categorías titular e interina', function () {
    DB::connection('pgsql_mitiv')->table('categorias')->insert([['id' => 1, 'nombre' => '0'], ['id' => 4, 'nombre' => '18'], ['id' => 6, 'nombre' => '20']]);
    $enMitiv = fn (?int $titular, ?int $interina) => DB::connection('pgsql_mitiv')->table('empleados')->update(['categoria_titular_id' => $titular, 'categoria_interina_id' => $interina]);
    $valores = fn () => app(Diferencias::class)->todas()->mapWithKeys(fn ($d) => [$d->campo => [$d->valorSco, $d->valorMitiv]])->all();
    $legajo = legajoVinculado($this->mitiv, ['categoria' => 20]);

    $enMitiv(6, 1);
    expect($valores())->toBe([]);

    $enMitiv(4, 6);
    expect($valores())->toBe(['categoria' => ['20', '18'], 'categoria_interina' => ['Sin interina', '20']]);

    $legajo->update(['categoria_interina' => 23]);
    $enMitiv(1, null);
    expect($valores())->toBe(['categoria' => ['20', null], 'categoria_interina' => ['23', 'Sin interina']]);

    $legajo->update(['categoria' => null]);
    expect($valores())->toBe([]);
});

test('estado: activo en el SCO y no en mitiv, o al revés', function () {
    legajoVinculado($this->mitiv);
    DB::connection('pgsql_mitiv')->table('empleados')->update(['espasivo' => true]);
    expect(clavesDiferencias())->toBe(['P-984-activo:estado']);

    PersonalEmpleado::query()->update(['estado' => 'pasivo']);
    expect(clavesDiferencias())->toBe([]);

    DB::connection('pgsql_mitiv')->table('empleados')->update(['espasivo' => false]);
    expect(clavesDiferencias())->toBe(['P-984-pasivo:estado']);
});

test('un pasivo no cuenta si la misma persona sigue activa en el SCO, y sus datos viejos no se comparan', function () {
    legajoVinculado($this->mitiv);
    legajoVinculado($this->mitiv, ['estado' => 'pasivo', 'domicilio' => 'VIEJO 1']);

    expect(clavesDiferencias())->toBe([]);
});

test('lista los activos que están en un solo sistema', function () {
    legajoVinculado($this->mitiv);
    PersonalEmpleado::create(['situacion' => 'S', 'legajo' => 7, 'estado' => 'activo', 'nombre' => 'SOLO SCO', 'documento' => '5', 'huella' => str_repeat('0', 32)]);
    PersonalEmpleado::create(['situacion' => 'S', 'legajo' => 8, 'estado' => 'pasivo', 'nombre' => 'PASIVO SIN VINCULO', 'huella' => str_repeat('0', 32)]);
    $solo = MitivFalso::empleado(['legajo' => 55, 'numero_documento' => '9']);
    MitivFalso::empleado(['legajo' => 56, 'espasivo' => true]);

    expect(clavesDiferencias())->toBe(['S-7-activo:sin_vinculo', "mitiv-$solo:solo_mitiv"]);
});

test('una diferencia revisada vuelve a aparecer si cambia el valor', function () {
    legajoVinculado($this->mitiv, ['fecha_ingreso' => '2001-05-01']);
    $servicio = app(Diferencias::class);
    $servicio->revisar('P-984-activo:ingreso', $this->usuario, 'Vale la del SCO');
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 0, 'revisadas' => 1])
        ->and($servicio->todas()[0]->revision->nota)->toBe('Vale la del SCO');

    PersonalEmpleado::where('legajo', 984)->update(['fecha_ingreso' => '2001-05-02']);
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 1, 'revisadas' => 0]);

    $servicio->revisar('P-984-activo:ingreso', $this->usuario, null);
    DB::connection('pgsql_mitiv')->table('empleados')->update(['fecha_ingreso' => '2004-03-16']);
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 1, 'revisadas' => 0])
        ->and(PersonalRevision::count())->toBe(1);
});

test('revisar y deshacer quedan en la auditoría', function () {
    legajoVinculado($this->mitiv, ['fecha_ingreso' => '2001-05-02']);
    $servicio = app(Diferencias::class);

    $servicio->revisar('P-984-activo:ingreso', $this->usuario, '  ');
    expect(PersonalRevision::first()->only(['campo', 'valor_sco', 'valor_mitiv', 'nota', 'user_id']))
        ->toBe(['campo' => 'ingreso', 'valor_sco' => '02/05/2001', 'valor_mitiv' => '15/03/2004', 'nota' => null, 'user_id' => $this->usuario->id]);

    $servicio->deshacer('P-984-activo:ingreso');
    expect($servicio->resumen()['ingreso'])->toBe(['pendientes' => 1, 'revisadas' => 0])
        ->and(Audit::where('auditable_type', PersonalRevision::class)->orderBy('id')->pluck('event')->all())->toBe(['created', 'deleted']);
});

test('la auditoría no guarda los datos personales ni la nota', function () {
    legajoVinculado($this->mitiv, ['cuil' => '27112223339']);
    $servicio = app(Diferencias::class);
    $servicio->revisar('P-984-activo:cuil', $this->usuario, 'nota privada');
    $servicio->revisar('P-984-activo:cuil', $this->usuario, 'otra nota');
    $servicio->deshacer('P-984-activo:cuil');

    $auditado = Audit::where('auditable_type', PersonalRevision::class)->get()->toJson();
    expect($auditado)->toContain('P-984-activo:cuil')
        ->not->toContain('27112223339')->not->toContain('27112223334')->not->toContain('nota privada')->not->toContain('otra nota');
});

test('no se puede revisar algo que hoy no es una diferencia', function () {
    legajoVinculado($this->mitiv);

    app(Diferencias::class)->revisar('P-984-activo:ingreso', $this->usuario, null);
})->throws(ModelNotFoundException::class);

test('el resumen trae todos los campos y consulta mitiv una vez por tabla', function () {
    legajoVinculado($this->mitiv, ['domicilio' => 'OTRO']);
    $servicio = app(Diferencias::class);
    DB::connection('pgsql_mitiv')->enableQueryLog();

    $resumen = $servicio->resumen($servicio->todas());

    expect(array_keys($resumen))->toBe(array_keys(Diferencias::CAMPOS))
        ->and($resumen['domicilio'])->toBe(['pendientes' => 1, 'revisadas' => 0])
        ->and($resumen['cuil'])->toBe(['pendientes' => 0, 'revisadas' => 0])
        ->and(DB::connection('pgsql_mitiv')->getQueryLog())->toHaveCount(2);
});
