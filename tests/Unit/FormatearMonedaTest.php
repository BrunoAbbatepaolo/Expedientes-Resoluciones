<?php

test('formatearMoneda interpreta formato argentino y bordes correctamente', function (mixed $entrada, string $esperado) {
    expect(formatearMoneda($entrada))->toBe($esperado);
})->with([
    'coma decimal sin miles' => ['12500,50', '12.500,50'],
    'miles con punto y coma decimal' => ['12.500,50', '12.500,50'],
    'signo pesos y miles con punto' => ['$ 12.500', '12.500,00'],
    'punto decimal corto' => ['12500.5', '12.500,50'],
    'entero sin separadores' => ['12500', '12.500,00'],
    'cadena vacía' => ['', ''],
    'texto no numérico' => ['abc', 'abc'],
    'nulo' => [null, ''],
    'espacios' => ['   ', ''],
    'millones con puntos sin coma' => ['1.250.000', '1.250.000,00'],
    'millones con puntos y coma decimal' => ['1.250.000,75', '1.250.000,75'],
    'punto decimal de dos dígitos' => ['12500.50', '12.500,50'],
    'decimal menor a cien' => ['12.50', '12,50'],
    'negativo argentino' => ['-12.500,50', '-12.500,50'],
    'formato inválido con dos comas' => ['12,50,50', '12,50,50'],
]);
