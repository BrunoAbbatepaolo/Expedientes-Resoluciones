<?php

use App\Services\Personal\Antiguedad;
use App\Services\Personal\Escalafon;
use Carbon\CarbonImmutable;

function fechaSco(string $fecha): CarbonImmutable
{
    return CarbonImmutable::parse($fecha);
}

test('la antigüedad usa la regla del SCO: año de 365 y mes de 30', function () {
    expect(Antiguedad::calcular(fechaSco('2010-03-01'), fechaSco('2023-05-15')))->toBe([13, 2, 14]);
});

test('sin ingreso, o con ingreso posterior a la fecha, no hay antigüedad', function () {
    expect(Antiguedad::calcular(null, fechaSco('2020-01-01')))->toBe([0, 0, 0])
        ->and(Antiguedad::calcular(fechaSco('2030-01-01'), fechaSco('2020-01-01')))->toBe([0, 0, 0]);
});

test('los servicios reconocidos se suman por componente', function () {
    expect(Antiguedad::sumar([10, 0, 0], [3, 6, 0], [0, 8, 25]))->toBe([14, 2, 25])
        ->and(Antiguedad::sumar([1, 11, 20], [0, 0, 15]))->toBe([2, 0, 5])
        ->and(Antiguedad::sumar([0, 0, 15], [0, 0, 15]))->toBe([0, 0, 30]);
});

test('con tres períodos largos no quedan más de 30 días ni más de 11 meses', function () {
    expect(Antiguedad::sumar([1, 11, 29], [1, 11, 29], [1, 11, 29]))->toBe([5, 11, 27]);
});

test('la edad son años cumplidos', function () {
    expect(Antiguedad::edad(fechaSco('1990-10-15'), fechaSco('2026-10-15')))->toBe(36)
        ->and(Antiguedad::edad(fechaSco('1990-10-16'), fechaSco('2026-10-15')))->toBe(35)
        ->and(Antiguedad::edad(null, fechaSco('2026-10-15')))->toBeNull();
});

test('el escalafón suma 2 % del básico por año, y con vales el básico es el 81 %', function () {
    expect(Escalafon::calcular(1000, false, 10))->toBe(['basico' => 1000.0, 'adicional' => 200.0, 'total' => 1200.0])
        ->and(Escalafon::calcular(1000, true, 10))->toBe(['basico' => 810.0, 'adicional' => 162.0, 'total' => 972.0]);
});
