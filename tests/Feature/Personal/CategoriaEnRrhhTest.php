<?php

use App\Livewire\Rrhh\Personal;
use App\Models\Permiso;
use App\Models\PersonalEmpleado;
use App\Models\User;
use App\Services\Rrhh\Alcance;
use App\Services\Rrhh\AlcanceFactory;
use App\Services\Rrhh\CamposLegajo;
use App\Services\Rrhh\Contracts\Legajos;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

// En mitiv las dos personas tienen categoría 18. En el SCO, GOMEZ tiene 20 y DIAZ no está vinculada.
beforeEach(function () {
    MitivFalso::crear();
    config(['sirex.personal_modo' => 'consulta']);
    DB::connection('pgsql_mitiv')->table('categorias')->insert([['id' => 4, 'nombre' => '18'], ['id' => 6, 'nombre' => '20'], ['id' => 7, 'nombre' => '21']]);
    $this->gomez = MitivFalso::empleadoRrhh(['apellido' => 'GOMEZ', 'nombre' => 'ANA', 'categoria_titular_id' => 4, 'categoria_interina_id' => 7]);
    $this->diaz = MitivFalso::empleadoRrhh(['apellido' => 'DIAZ', 'nombre' => 'LUIS', 'categoria_titular_id' => 4]);
    $this->rrhh = User::factory()->create();
    Permiso::create(['user_id' => $this->rrhh->id, 'nombre' => 'rrhh_ver']);
    $this->alcance = app(AlcanceFactory::class)->para($this->rrhh);
});

function categoriaSco(int $mitivId, ?int $categoria, ?int $interina = null, string $estado = 'activo'): PersonalEmpleado
{
    return PersonalEmpleado::create(['situacion' => 'P', 'legajo' => $mitivId, 'estado' => $estado, 'nombre' => 'X', 'categoria' => $categoria,
        'categoria_interina' => $interina, 'mitiv_empleado_id' => $mitivId, 'huella' => str_repeat('0', 32)]);
}

/** @return array<string, string|null> apellido => categoría titular del listado */
function categoriasDelListado(Alcance $alcance, array $filtros = []): array
{
    return collect(app(Legajos::class)->buscar($alcance, $filtros)->items())->mapWithKeys(fn ($e) => [$e->apellido => $e->categoriaTitular?->nombre])->all();
}

/** @return array{?string, ?string} titular e interina de la ficha */
function categoriasDeLaFicha(Alcance $alcance, int $id): array
{
    $ficha = app(Legajos::class)->ficha($alcance, $id);
    $campos = CamposLegajo::grupos($ficha['empleado'], $ficha['nivel'])[0]['campos'];

    return [$campos['Categoría titular'], $campos['Categoría interina']];
}

test('el listado muestra la categoría del SCO; sin vínculo queda la de mitiv', function () {
    categoriaSco($this->gomez, 20);

    expect(categoriasDelListado($this->alcance))->toBe(['DIAZ' => '18', 'GOMEZ' => '20']);
});

test('la ficha muestra titular e interina del SCO, y no la interina que solo está en mitiv', function () {
    $sco = categoriaSco($this->gomez, 20, 23);
    expect(categoriasDeLaFicha($this->alcance, $this->gomez))->toBe(['20', '23']);

    $sco->update(['categoria_interina' => null]);
    expect(categoriasDeLaFicha($this->alcance, $this->gomez))->toBe(['20', null])
        ->and(categoriasDeLaFicha($this->alcance, $this->diaz))->toBe(['18', null]);
});

test('si el SCO no tiene categoría quedan las de mitiv', function () {
    categoriaSco($this->gomez, null);

    expect(categoriasDeLaFicha($this->alcance, $this->gomez))->toBe(['18', '21']);
});

test('quien figura activo y pasivo en el SCO lleva la categoría del activo', function () {
    categoriaSco($this->gomez, 20);
    categoriaSco($this->gomez, 15, estado: 'pasivo');

    expect(categoriasDelListado($this->alcance)['GOMEZ'])->toBe('20');
});

test('el filtro busca por la categoría que se muestra', function () {
    categoriaSco($this->gomez, 20);

    expect(categoriasDelListado($this->alcance, ['categoria_id' => 20]))->toBe(['GOMEZ' => '20'])
        ->and(categoriasDelListado($this->alcance, ['categoria_id' => 18]))->toBe(['DIAZ' => '18']);
});

test('el filtro ofrece también las categorías que solo están en el SCO, en orden', function () {
    categoriaSco($this->gomez, 9);

    expect(app(Legajos::class)->categorias()->all())->toBe([9 => '9', 18 => '18', 20 => '20', 21 => '21']);
    Livewire::actingAs($this->rrhh)->test(Personal::class)->set('categoriaId', 9)->assertSee('GOMEZ, ANA')->assertDontSee('DIAZ, LUIS');
});

test('con Personal apagado todo sigue con mitiv, sin consultar los datos del SCO', function () {
    config(['sirex.personal_modo' => 'apagado']);
    categoriaSco($this->gomez, 20);
    DB::connection('mysql_admin')->enableQueryLog();

    expect(categoriasDelListado($this->alcance, ['categoria_id' => 18]))->toBe(['DIAZ' => '18', 'GOMEZ' => '18'])
        ->and(categoriasDeLaFicha($this->alcance, $this->gomez))->toBe(['18', '21'])
        ->and(app(Legajos::class)->categorias()->all())->toBe([18 => '18', 20 => '20', 21 => '21'])
        ->and(collect(DB::connection('mysql_admin')->getQueryLog())->pluck('query')->implode(' '))->not->toContain('personal_empleados');
});
