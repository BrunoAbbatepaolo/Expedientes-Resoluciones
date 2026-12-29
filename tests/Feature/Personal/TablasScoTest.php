<?php

use App\Services\Personal\Sco\TablasSco;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ExportacionScoFalsa;

/** Convierte una fila del SCO; las columnas que no se indican van vacías. */
function convertirSco(string $destino, string $origen, array $campos, array $contexto = ['empleados' => [], 'codigos' => []]): array
{
    $fila = $campos + array_fill_keys(explode(' ', ExportacionScoFalsa::COLUMNAS[$origen]), '');

    return (TablasSco::todas()[$destino]->convertir)($fila, $origen, $contexto);
}

test('los campos reutilizados del legajo van a su significado real', function () {
    $r = convertirSco('personal_empleados', 'demp', ['SIT' => 'P', 'NLEG' => '984', 'LIC01' => '4000', 'LIC03' => '25', 'HORA' => '75',
        'LIC13' => '10', 'LIC14' => '0', 'OBSPRIV' => 'MODIFICACION O BAJA', 'FECVIG1' => '26/04/279', 'CUIL' => '20-11222333-4', 'VALES' => 'S']);

    expect($r['motivo'])->toBeNull()
        ->and($r['datos'])->toMatchArray(['estado' => 'activo', 'codigo_postal' => '4000', 'dedicacion_funcional' => 25, 'extension_horaria' => '75',
            'licencias_adeudadas' => '{"2013":10}', 'privados_observaciones' => null, 'inicio_transitoriedad' => null, 'cuil' => '20112223334', 'vales' => true])
        ->and($r['avisos'])->toBe(['Fecha rota en FECVIG1']);
});

test('el cartel ALTA de OBSPRIV se descarta y otro texto se conserva', function (string $texto, ?string $esperado) {
    $r = convertirSco('personal_empleados', 'demp', ['SIT' => 'P', 'NLEG' => '984', 'OBSPRIV' => $texto]);

    expect($r['datos']['privados_observaciones'])->toBe($esperado);
})->with([['ALTA', null], ['CERTIFICADO ANSES', 'CERTIFICADO ANSES']]);

test('un pasivo lleva su baja y deja vacío lo que empbaj no tiene', function () {
    $r = convertirSco('personal_empleados', 'empbaj', ['SIT' => 'S', 'NLEG' => '984', 'FECBAJ' => '01/03/2020', 'RESBAJ' => '123/20', 'CAT' => '19']);

    expect($r['datos'])->toMatchArray(['estado' => 'pasivo', 'fecha_baja' => '2020-03-01', 'resolucion_baja' => '123/20', 'categoria' => 19,
        'codigo_postal' => null, 'vales' => null, 'licencias_adeudadas' => null]);
});

test('activos y pasivos convierten a las mismas columnas (se insertan juntos)', function () {
    $base = ['SIT' => 'P', 'NLEG' => '1'];

    expect(array_keys(convertirSco('personal_empleados', 'demp', $base)['datos']))
        ->toBe(array_keys(convertirSco('personal_empleados', 'empbaj', $base)['datos']));
});

test('novedades: período inválido se rechaza y lo desconocido se marca', function () {
    $base = ['SIT' => 'P', 'NLEG' => '984', 'ANO' => '2026', 'MES' => '8', 'CODIGO' => '113', 'MONTO' => '150.5'];

    expect(convertirSco('personal_novedades', 'noreas', ['ANO' => '7201'] + $base)['motivo'])->toBe('Período inválido')
        ->and(convertirSco('personal_novedades', 'noreas', ['MES' => '70'] + $base)['motivo'])->toBe('Período inválido')
        ->and(convertirSco('personal_novedades', 'noreas', ['SIT' => ''] + $base)['motivo'])->toBe('Sin situación o legajo')
        ->and(convertirSco('personal_novedades', 'noreas', ['CODIGO' => '0'] + $base)['motivo'])->toBe('Sin código')
        ->and(convertirSco('personal_novedades', 'noreas', $base)['datos'])->toMatchArray(['monto' => '150.50', 'sin_empleado' => true, 'codigo_desconocido' => true])
        ->and(convertirSco('personal_novedades', 'noreas', $base, ['empleados' => ['P|984' => true], 'codigos' => [113 => true]])['datos'])
        ->toMatchArray(['sin_empleado' => false, 'codigo_desconocido' => false])
        // El mismo legajo en otra situación es otra persona.
        ->and(convertirSco('personal_novedades', 'noreas', $base, ['empleados' => ['S|984' => true], 'codigos' => []])['datos']['sin_empleado'])->toBeTrue();
});

test('la oficina 0 (Intervención) existe: se importa y el legajo la conserva', function () {
    $oficina = convertirSco('personal_oficinas', 'oficina', ['CODOF' => '0', 'CODSUBOF' => '0', 'OFI' => 'INTERVENCION']);

    expect($oficina['motivo'])->toBeNull()
        ->and($oficina['datos'])->toMatchArray(['codigo' => 0, 'nombre' => 'INTERVENCION'])
        ->and(convertirSco('personal_oficinas', 'oficina', ['OFI' => 'SIN NUMERO'])['motivo'])->toBe('Sin código')
        ->and(convertirSco('personal_empleados', 'demp', ['SIT' => 'P', 'NLEG' => '1', 'CODOF' => '0'])['datos']['oficina'])->toBe(0)
        ->and(convertirSco('personal_empleados', 'demp', ['SIT' => 'P', 'NLEG' => '1'])['datos']['oficina'])->toBeNull();
});

test('un familiar con código 0 o sin documento se acepta', function () {
    $r = convertirSco('personal_familiares', 'asig', ['SIT' => 'P', 'NLEG' => '984', 'CODIGO' => '0', 'INIESC' => 'X', 'MONAYU' => '170']);

    expect($r['motivo'])->toBeNull()
        ->and($r['datos'])->toMatchArray(['codigo' => 0, 'documento' => '', 'inicio_escolar' => true, 'fin_escolar' => false, 'monto_ayuda' => '170.00', 'sin_empleado' => true]);
});

test('inasistencias y horas extras sin fecha posible se rechazan', function () {
    $base = ['SIT' => 'P', 'NLEG' => '984'];

    expect(convertirSco('personal_inasistencias', 'ausen', ['DIA' => '31', 'MES' => '2', 'ANO' => '2010', 'CODINA' => '19'] + $base)['motivo'])->toBe('Fecha inválida')
        ->and(convertirSco('personal_inasistencias', 'ausen', ['DIA' => '3', 'MES' => '2', 'ANO' => '2010', 'CODINA' => '19'] + $base)['datos']['fecha'])->toBe('2010-02-03')
        ->and(convertirSco('personal_horas_extras', 'hsex', ['FECHA' => '01/02/99'] + $base)['motivo'])->toBe('Fecha inválida')
        ->and(convertirSco('personal_horas_extras', 'hsex', ['FECHA' => '01/02/1999', 'IMP50' => '3'] + $base)['datos'])->toMatchArray(['fecha' => '1999-02-01', 'importe_hora_50' => '3.00']);
});

test('cada tabla tiene su clave como índice único y las columnas que arma el mapa', function (string $destino) {
    $tabla = TablasSco::todas()[$destino];
    $indices = collect(Schema::connection('mysql_admin')->getIndexes($destino))->where('unique', true)->pluck('columns')->all();
    $campos = ['SIT' => 'P', 'NLEG' => '1', 'CODIGO' => '1', 'CODOF' => '1', 'CATE' => '1', 'CODINA' => '1', 'ANO' => '2020', 'MES' => '1', 'DIA' => '1', 'FECHA' => '01/01/2020'];
    $origen = $tabla->origenes[0];
    $columnas = array_flip(explode(' ', ExportacionScoFalsa::COLUMNAS[$origen]));
    $datos = convertirSco($destino, $origen, array_intersect_key($campos, $columnas))['datos'];

    expect($indices)->toContain($tabla->clave)
        ->and(array_diff(array_keys($datos), Schema::connection('mysql_admin')->getColumnListing($destino)))->toBe([])
        ->and(Schema::connection('mysql_admin')->hasColumns($destino, ['huella', 'created_at', 'updated_at']))->toBeTrue();
})->with(['personal_codigos', 'personal_oficinas', 'personal_categorias', 'personal_tipos_inasistencia', 'personal_empleados',
    'personal_familiares', 'personal_novedades', 'personal_inasistencias', 'personal_horas_extras']);
