<?php

use App\Services\Personal\Sco\LectorSco;
use Tests\Support\ExportacionScoFalsa;

test('los nombres de columna salen del esquema, aunque cambie el orden', function () {
    $carpeta = ExportacionScoFalsa::crear([]);
    file_put_contents($carpeta.'/codigo.tsv', "19\tENFERMEDAD\n");
    file_put_contents($carpeta.'/otro.sql', "CREATE TABLE IF NOT EXISTS `codigo` (\n  `CODINA` TEXT,\n  `DESC` VARCHAR(20)\n);\n");

    $filas = iterator_to_array((new LectorSco($carpeta, $carpeta.'/otro.sql'))->filas('codigo'));

    expect($filas)->toBe([['linea' => 1, 'fila' => ['CODINA' => '19', 'DESC' => 'ENFERMEDAD'], 'cruda' => "19\tENFERMEDAD"]]);
});

test('una fila con columnas de menos o de más se devuelve sin leer y no corre las siguientes', function () {
    $carpeta = ExportacionScoFalsa::crear([]);
    file_put_contents($carpeta.'/codigo.tsv', "1\t19\n2\t20\tTARDE\tOTRA\n3\t21\tLICENCIA\n");

    $filas = iterator_to_array((new LectorSco($carpeta))->filas('codigo'));

    expect(array_column($filas, 'fila'))->toBe([null, null, ['RECNUM' => '3', 'CODINA' => '21', 'DESC' => 'LICENCIA']])
        ->and(array_column($filas, 'linea'))->toBe([1, 2, 3])
        ->and($filas[0]['cruda'])->toBe("1\t19");
});

test('las comillas se conservan literales y la última columna vacía no se pierde', function () {
    $carpeta = ExportacionScoFalsa::crear(['codigo' => [['CODINA' => '19', 'DESC' => '"SIN CERRAR'], ['CODINA' => '20', 'DESC' => '']]]);

    $filas = array_column(iterator_to_array((new LectorSco($carpeta))->filas('codigo')), 'fila');

    expect($filas[0]['DESC'])->toBe('"SIN CERRAR')->and($filas[1]['DESC'])->toBe('');
});

test('si falta un archivo avisa cuál', function () {
    $carpeta = ExportacionScoFalsa::crear([]);
    unlink($carpeta.'/noreas.tsv');

    expect(fn () => iterator_to_array((new LectorSco($carpeta))->filas('noreas')))->toThrow(RuntimeException::class, 'noreas.tsv')
        ->and(fn () => new LectorSco($carpeta, $carpeta.'/falta.sql'))->toThrow(RuntimeException::class, 'falta.sql');
});

test('si el esquema no tiene la tabla avisa cuál', function () {
    $carpeta = ExportacionScoFalsa::crear([]);
    file_put_contents($carpeta.'/vacio.sql', '');

    expect(fn () => iterator_to_array((new LectorSco($carpeta, $carpeta.'/vacio.sql'))->filas('demp')))->toThrow(RuntimeException::class, 'demp');
});
