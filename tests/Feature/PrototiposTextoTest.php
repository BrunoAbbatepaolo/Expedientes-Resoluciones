<?php

use App\Services\Resoluciones\Documento;

test('Transferencias corrige el texto legal y condiciona plural y cónyuges al cotitular nuevo', function () {
    $conCotitular = Documento::html('Transferencias', [
        'nombre_titular_nuevo' => 'JUAN PEREZ',
        'nombre_cotitular_nuevo' => 'MARIA GOMEZ',
    ]);

    expect($conCotitular)
        ->toContain('se encuentra adjunto el Boleto')
        ->not->toContain('adjuvant')
        ->toContain('a favor de los Señores')
        ->toContain('cónyuges en primeras nupcias');

    $sinCotitular = Documento::html('Transferencias', [
        'nombre_titular_nuevo' => 'JUAN PEREZ',
        'nombre_cotitular_nuevo' => '',
    ]);

    expect($sinCotitular)
        ->toContain('a favor de el/la Señor/a')
        ->not->toContain('a favor de los Señores')
        ->not->toContain('cónyuges en primeras nupcias');
});

test('Rectificacion corrige typos y elimina el /2012 fijo en el artículo 2', function () {
    $html = Documento::html('Rectificacion', [
        'num_res_adjudicacion' => '450/2020',
    ]);

    expect($html)
        ->toContain('instrumento legal respectivo')
        ->not->toContain('respective')
        ->not->toContain('según es siguiente detalle')
        ->not->toContain('/2012');

    expect(strip_tags($html))->toContain('Resolución N° 450/2020 en un todo de acuerdo');

    expect(substr_count($html, 'según el siguiente detalle'))->toBe(2);

    $editable = Documento::html('Rectificacion', [], [], true);
    expect($editable)->toContain('placeholder="[NÚMERO/AÑO]"');
});

test('Resciciones corrige la frase duplicada en la cláusula Décimo Primera', function () {
    $html = Documento::html('Resciciones', []);

    expect($html)
        ->toContain('facultando al Instituto de Vivienda a dar por finalizado')
        ->not->toContain('facultando al Instituto de Vivienda de la cláusula Décimo Primera, dar por finalizado');
});
