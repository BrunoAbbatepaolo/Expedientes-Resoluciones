<?php

use App\Models\PersonalCategoria;
use App\Models\PersonalOficina;
use App\Services\Personal\Reportes\Catalogo;
use App\Services\Personal\Reportes\Columnas;
use App\Services\Personal\Reportes\Filtros;
use App\Services\Personal\Reportes\Motor;
use Tests\Support\PersonalFalso;

/** Filas del reporte (todas, sin importar el grupo) solo con las columnas pedidas. */
function filasDe(string $clave, array $filtros, array $columnas, ?string $orden = null): array
{
    $r = (new Motor)->ejecutar(Catalogo::buscar($clave), $filtros, $orden, null, $columnas);

    return array_merge(...array_column($r['grupos'], 'filas'));
}

test('el catálogo tiene los 16 reportes y todos corren, también sin datos', function () {
    expect(Catalogo::todos())->toHaveCount(16);

    foreach (Catalogo::todos() as $reporte) {
        $filtros = $reporte->fuente === 'novedades' ? ['anio' => '2026'] : [];
        expect((new Motor)->ejecutar($reporte, $filtros)['total'])->toBe(0);
    }
});

test('cada filtro, columna y orden del catálogo existe, y todo corre con una fila vacía', function () {
    PersonalFalso::empleado(['nombre' => null]);
    PersonalFalso::empleado(['nombre' => null, 'estado' => 'pasivo']);
    PersonalFalso::novedad(['monto' => null]);
    PersonalFalso::familiar(['nombre' => null]);

    foreach (Catalogo::todos() as $reporte) {
        $columnas = Columnas::para($reporte->fuente);
        expect(array_diff($reporte->columnas, array_keys($columnas)))->toBe([])
            ->and(array_diff($reporte->filtros, array_keys(Filtros::DEFINICIONES)))->toBe([]);
        foreach (array_keys($reporte->ordenes) as $orden) {
            foreach ([null, ...array_keys($reporte->agrupaciones)] as $grupo) {
                $r = (new Motor)->ejecutar($reporte, $reporte->fuente === 'novedades' ? ['anio' => '2026'] : [], $orden, $grupo, array_keys($columnas));
                expect($r['columnas'])->toHaveCount(count($columnas));
            }
        }
    }
});

test('el listado de personal trae solo activos y filtra', function () {
    PersonalFalso::fila(PersonalOficina::class, ['codigo' => 72, 'subcodigo' => 0, 'nombre' => 'COMPUTOS']);
    PersonalFalso::fila(PersonalOficina::class, ['codigo' => 72, 'subcodigo' => 2, 'nombre' => 'COMPUTOS', 'subnombre' => 'REDES']);
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'ZETA', 'oficina' => 72, 'categoria' => 20, 'sexo' => 'F', 'fecha_ingreso' => '2010-01-01']);
    PersonalFalso::empleado(['legajo' => 2, 'nombre' => 'ALFA', 'oficina' => 5, 'categoria' => 18, 'sexo' => 'M', 'fecha_ingreso' => '2015-06-30']);
    PersonalFalso::empleado(['legajo' => 1, 'situacion' => 'S', 'nombre' => 'BETA']);
    PersonalFalso::empleado(['legajo' => 3, 'nombre' => 'PASIVO', 'estado' => 'pasivo']);

    expect(filasDe('personal-general', [], ['situacion', 'legajo', 'nombre']))->toBe([['P', 2, 'ALFA'], ['S', 1, 'BETA'], ['P', 1, 'ZETA']])
        ->and(filasDe('personal-general', ['oficina' => '72'], ['oficina']))->toBe([['COMPUTOS']])
        ->and(filasDe('personal-general', ['cat_desde' => '19'], ['nombre']))->toBe([['ZETA']])
        ->and(filasDe('personal-general', ['cat_hasta' => '19'], ['nombre']))->toBe([['ALFA']])
        ->and(filasDe('personal-general', ['sexo' => 'M'], ['nombre']))->toBe([['ALFA']])
        ->and(filasDe('personal-general', ['situacion' => 'S'], ['nombre']))->toBe([['BETA']])
        ->and(filasDe('personal-general', ['ingreso_desde' => '2015-06-30', 'ingreso_hasta' => '2015-06-30'], ['nombre', 'ingreso']))->toBe([['ALFA', '30/06/2015']])
        ->and(filasDe('pasivos', [], ['nombre']))->toBe([['PASIVO']]);
});

test('sin vales y sin bono incluyen a quien no tiene el dato', function () {
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'CON', 'vales' => true, 'bono_maternal' => true]);
    PersonalFalso::empleado(['legajo' => 2, 'nombre' => 'SIN', 'vales' => false, 'bono_maternal' => false]);
    PersonalFalso::empleado(['legajo' => 3, 'nombre' => 'VACIO']);

    expect(filasDe('personal-sin-vales', [], ['nombre']))->toBe([['SIN'], ['VACIO']])
        ->and(filasDe('personal-sin-bono', [], ['nombre']))->toBe([['SIN'], ['VACIO']]);
});

test('cumpleaños por mes, en orden de día, con la edad a la fecha pedida', function () {
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'A', 'fecha_nacimiento' => '1980-11-20']);
    PersonalFalso::empleado(['legajo' => 2, 'nombre' => 'B', 'fecha_nacimiento' => '1990-11-03']);
    PersonalFalso::empleado(['legajo' => 3, 'nombre' => 'C', 'fecha_nacimiento' => '1990-12-01']);
    PersonalFalso::empleado(['legajo' => 4, 'nombre' => 'D']);

    expect(filasDe('personal-cumpleanos', ['mes_nacimiento' => '11', 'referencia' => '2026-11-10'], ['nombre', 'edad']))->toBe([['B', 36], ['A', 45]])
        ->and(filasDe('personal-sin-vales', ['edad_min' => '36', 'edad_max' => '40', 'referencia' => '2026-11-10'], ['nombre']))->toBe([['B']]);
});

test('antigüedad total: ingreso más servicios públicos y privados, mayor primero', function () {
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'NUEVA', 'fecha_ingreso' => '2020-01-01', 'publicos_anios' => 1]);
    PersonalFalso::empleado(['legajo' => 2, 'nombre' => 'VIEJA', 'fecha_ingreso' => '2010-01-01', 'publicos_anios' => 3, 'publicos_meses' => 6, 'privados_meses' => 8, 'privados_dias' => 25]);

    expect(filasDe('personal-antiguedad', ['referencia' => '2020-01-01'], ['nombre', 'antiguedad', 'antiguedad_total']))
        ->toBe([['VIEJA', '10 a 0 m 0 d', '14 a 2 m 25 d'], ['NUEVA', '0 a 0 m 0 d', '1 a 0 m 0 d']])
        ->and(filasDe('personal-antiguedad', ['referencia' => '2020-01-01', 'antiguedad_anios' => '14'], ['nombre']))->toBe([['VIEJA']]);
});

test('escalafón con categoría interina', function () {
    PersonalFalso::fila(PersonalCategoria::class, ['categoria' => 18, 'basico' => 1000]);
    PersonalFalso::fila(PersonalCategoria::class, ['categoria' => 20, 'basico' => 1500]);
    PersonalFalso::empleado(['categoria' => 18, 'categoria_interina' => 20, 'fecha_ingreso' => '2012-01-01', 'publicos_anios' => 2, 'privados_anios' => 9, 'vales' => true]);

    // 8 años desde el ingreso + 2 públicos (los privados no cuentan para el escalafón).
    expect(filasDe('personal-escalafon', ['referencia' => '2020-01-01'], ['anios_totales', 'basico', 'adicional', 'sueldo', 'dif_interina', 'adicional_interina']))
        ->toBe([[10, 810.0, 162.0, 972.0, 405.0, 81.0]]);
});

test('la extensión horaria acepta el dato con o sin %', function () {
    PersonalFalso::empleado(['legajo' => 1, 'nombre' => 'A', 'extension_horaria' => '75', 'dedicacion_funcional' => 25]);
    PersonalFalso::empleado(['legajo' => 2, 'nombre' => 'B', 'extension_horaria' => '75%', 'dedicacion_funcional' => 25]);
    PersonalFalso::empleado(['legajo' => 3, 'nombre' => 'C', 'extension_horaria' => '100', 'dedicacion_funcional' => 25]);
    PersonalFalso::empleado(['legajo' => 4, 'nombre' => 'D', 'extension_horaria' => 'L.D.']);

    expect(filasDe('personal-tarjetas', ['ext_horaria' => '75-25'], ['nombre']))->toBe([['A'], ['B']])
        ->and(filasDe('personal-tarjetas', ['ext_horaria' => 'ld'], ['nombre']))->toBe([['D']]);
});

test('novedades: exige año o legajo', function () {
    Filtros::validar(Catalogo::buscar('novedades'), ['mes' => '11']);
})->throws(InvalidArgumentException::class, 'Indicá el año o el legajo');

test('novedades: suma por código sin duplicar a quien está activo y pasivo ni mezclar situaciones', function () {
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::codigo(302, 'A', 'HIJO');
    PersonalFalso::empleado(['nombre' => 'NOMBRE VIEJO', 'estado' => 'pasivo']);
    PersonalFalso::empleado(['nombre' => 'GOMEZ ANA']);
    PersonalFalso::empleado(['situacion' => 'S', 'nombre' => 'OTRA PERSONA']);
    PersonalFalso::novedad(['monto' => 100.10]);
    PersonalFalso::novedad(['situacion' => 'S', 'monto' => 50.20]);
    PersonalFalso::novedad(['codigo' => 302, 'monto' => 7]);
    PersonalFalso::novedad(['codigo' => 999, 'monto' => -3]);
    PersonalFalso::novedad(['mes' => 10, 'monto' => 1000]);

    $r = (new Motor)->ejecutar(Catalogo::buscar('novedades'), ['anio' => '2026', 'mes' => '11'], 'legajo', 'codigo', ['nombre', 'monto']);

    expect(array_column($r['grupos'], 'titulo'))->toBe(['Código 160 - SEGURO', 'Código 302 - HIJO', 'Código 999 - Sin descripción'])
        ->and($r['grupos'][0]['filas'])->toBe([['GOMEZ ANA', 100.10], ['OTRA PERSONA', 50.20]])
        ->and($r['grupos'][0]['sumas'])->toBe(['monto' => 150.30])
        ->and($r['total'])->toBe(4)
        ->and(filasDe('novedades', ['anio' => '2026', 'mes' => '11', 'tipo' => 'A'], ['codigo']))->toBe([[302]])
        ->and(filasDe('novedades', ['legajo' => '984', 'situacion' => 'P', 'codigo' => '160'], ['periodo', 'monto']))->toHaveCount(2);
});

test('retenciones y asignaciones juntas no se suman entre sí', function () {
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::codigo(302, 'A', 'HIJO');
    PersonalFalso::novedad();
    $una = (new Motor)->ejecutar(Catalogo::buscar('novedades'), ['anio' => '2026']);
    PersonalFalso::novedad(['codigo' => 302]);
    $dos = (new Motor)->ejecutar(Catalogo::buscar('novedades'), ['anio' => '2026']);
    $porTipo = (new Motor)->ejecutar(Catalogo::buscar('novedades'), ['anio' => '2026'], null, 'tipo');

    expect($una['sumas'])->toBe(['monto' => 100.0])
        ->and($dos['sumas'])->toBe([])
        ->and($porTipo['sumas'])->toBe([])
        ->and(array_column($porTipo['grupos'], 'sumas'))->toBe([['monto' => 100.0], ['monto' => 100.0]]);
});

test('con límite avisa y las sumas incluyen todas las filas', function () {
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    foreach ([1, 2, 3] as $legajo) {
        PersonalFalso::novedad(['legajo' => $legajo]);
    }
    $r = (new Motor)->ejecutar(Catalogo::buscar('novedades'), ['anio' => '2026'], limite: 2);

    expect($r['truncado'])->toBeTrue()->and($r['total'])->toBe(3)->and($r['sumas'])->toBe(['monto' => 300.0])
        ->and($r['grupos'][0]['filas'])->toHaveCount(2)->and($r['grupos'][0]['sumas'])->toBe(['monto' => 300.0]);
});

test('familiares con el nombre del empleado y del tipo de asignación', function () {
    PersonalFalso::codigo(302, 'A', 'HIJO');
    PersonalFalso::empleado();
    PersonalFalso::familiar(['fecha_nacimiento' => '2016-03-01']);

    expect(filasDe('familiares', ['referencia' => '2026-03-01'], ['empleado', 'parentesco', 'nombre', 'edad']))->toBe([['GOMEZ ANA', 'HIJO', 'GOMEZ LUZ', 10]]);
});

test('un filtro inválido se rechaza en vez de ignorarse', function (string $filtro, string $valor) {
    Filtros::validar(Catalogo::buscar('personal-general'), [$filtro => $valor]);
})->with([['situacion', 'ZZ'], ['oficina', 'x'], ['cat_desde', '-1'], ['ingreso_desde', '2026-02-31'], ['ingreso_hasta', 'ayer']])
    ->throws(InvalidArgumentException::class);

test('validar deja solo los filtros del reporte que tienen valor', function () {
    expect(Filtros::validar(Catalogo::buscar('personal-general'), ['sexo' => 'F', 'cat_desde' => '', 'codigo' => '5', 'situacion' => ['P']]))->toBe(['sexo' => 'F']);
});
