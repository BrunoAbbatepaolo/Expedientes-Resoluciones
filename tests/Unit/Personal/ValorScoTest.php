<?php

use App\Services\Personal\Sco\ValorSco;

test('fechas del SCO', function (?string $texto, ?string $fecha, bool $rota) {
    expect(ValorSco::fecha($texto)?->toDateString())->toBe($fecha)
        ->and(ValorSco::fechaRota($texto))->toBe($rota);
})->with([
    ['04/09/2026', '2026-09-04', false],
    [null, null, false],
    ['', null, false],
    ['  /  /    ', null, false],
    ['00/00/0000', null, false],
    ['26/04/279', null, true],
    ['01/02/99', null, true],
    ['31/02/2020', null, true],
    ['01/01/1850', null, true],
    ['01/01/2101', null, true],
]);

test('números y textos del SCO', function () {
    expect(ValorSco::entero(' 072'))->toBe(72)
        ->and(ValorSco::entero(''))->toBe(0)
        ->and(ValorSco::referencia('0'))->toBeNull()
        ->and(ValorSco::referencia('19'))->toBe(19)
        ->and(ValorSco::decimal('150.5'))->toBe('150.50')
        ->and(ValorSco::decimal('-20'))->toBe('-20.00')
        ->and(ValorSco::decimal('.5'))->toBe('0.50')
        ->and(ValorSco::decimal(''))->toBeNull()
        ->and(ValorSco::texto('  PEÑA "X" '))->toBe('PEÑA "X"')
        ->and(ValorSco::texto('   '))->toBeNull()
        ->and(ValorSco::digitos('20-11222333-4'))->toBe('20112223334')
        ->and(ValorSco::digitos(' - '))->toBeNull();
});
