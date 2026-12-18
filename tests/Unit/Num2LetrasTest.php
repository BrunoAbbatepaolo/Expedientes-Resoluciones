<?php

use App\Livewire\CrearResolucion;

test('convierte números a letras según la norma', function (int $numero, string $esperado) {
    expect(convertNumberToLetters($numero))->toBe($esperado);
})->with([
    [1, 'UNO'],
    [16, 'DIECISÉIS'],
    [21, 'VEINTIUNO'],
    [22, 'VEINTIDÓS'],
    [30, 'TREINTA'],
    [31, 'TREINTA Y UNO'],
    [90, 'NOVENTA'],
    [100, 'CIEN'],
    [101, 'CIENTO UNO'],
    [110, 'CIENTO DIEZ'],
    [999, 'NOVECIENTOS NOVENTA Y NUEVE'],
    [1000, 'MIL'],
    [1100, 'MIL CIEN'],
    [2030, 'DOS MIL TREINTA'],
    [21000, 'VEINTIÚN MIL'],
    [31000, 'TREINTA Y UN MIL'],
    [100000, 'CIEN MIL'],
    [101000, 'CIENTO UN MIL'],
    [1000000, 'UN MILLÓN'],
    [1000001, 'UN MILLÓN UNO'],
    [21000000, 'VEINTIÚN MILLONES'],
    [2500300, 'DOS MILLONES QUINIENTOS MIL TRESCIENTOS'],
]);

test('num2letras con montos típicos', function () {
    expect(num2letras('1530.5'))->toBe('MIL QUINIENTOS TREINTA con 50/100')
        ->and(num2letras('$ 100'))->toBe('CIEN con 00/100')
        ->and(num2letras('0'))->toBe('');
});

test('num2letras interpreta el monto igual que formatearMoneda (formato argentino)', function (string $entrada, string $esperado) {
    expect(num2letras($entrada))->toBe($esperado);
})->with([
    'millones con puntos y coma decimal' => ['1.500.000,50', 'UN MILLÓN QUINIENTOS MIL con 50/100'],
    'miles con punto' => ['1.500', 'MIL QUINIENTOS con 00/100'],
    'coma decimal sin miles' => ['12500,5', 'DOCE MIL QUINIENTOS con 50/100'],
    'signo pesos y miles' => ['$ 12.500', 'DOCE MIL QUINIENTOS con 00/100'],
    'punto decimal' => ['1500000.50', 'UN MILLÓN QUINIENTOS MIL con 50/100'],
    'texto no numérico' => ['abc', ''],
]);

test('enLetras del editor da lo mismo que al guardar con formato argentino', function () {
    $componente = new CrearResolucion;

    expect($componente->enLetras('1.500.000,50'))->toBe('UN MILLÓN QUINIENTOS MIL con 50/100')
        ->and($componente->enLetras('abc'))->toBe('');
});
