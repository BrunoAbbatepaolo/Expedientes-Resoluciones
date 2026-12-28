<?php

use App\Enums\ModoPersonal;
use App\Support\CatalogoPermisos;

test('el modo sale de la configuración y un valor desconocido apaga el módulo', function (string $valor, ModoPersonal $modo, bool $visible) {
    config(['sirex.personal_modo' => $valor]);

    expect(ModoPersonal::actual())->toBe($modo)
        ->and(ModoPersonal::actual()->visible())->toBe($visible);
})->with(fn () => [
    ['apagado', ModoPersonal::Apagado, false],
    ['consulta', ModoPersonal::Consulta, true],
    ['carga', ModoPersonal::Carga, true],
    ['cualquiera', ModoPersonal::Apagado, false],
]);

test('sin configurar nada el módulo está apagado', function () {
    expect(ModoPersonal::actual())->toBe(ModoPersonal::Apagado);
});

test('los permisos de Personal se apoyan en personal_ver y no en rrhh_ver', function () {
    expect(CatalogoPermisos::normalizar(['personal_administrar']))->toBe(['personal_ver', 'personal_administrar'])
        ->and(CatalogoPermisos::normalizar(['personal_editar']))->toBe(['personal_ver', 'personal_editar'])
        ->and(CatalogoPermisos::normalizar(['rrhh_editar']))->not->toContain('personal_ver')
        ->and(CatalogoPermisos::porOficina())->not->toContain('personal_ver');
});
