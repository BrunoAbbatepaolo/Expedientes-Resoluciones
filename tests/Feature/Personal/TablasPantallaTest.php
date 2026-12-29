<?php

use App\Livewire\Personal\Tablas;
use App\Models\PersonalCategoria;
use App\Models\PersonalOficina;
use App\Models\PersonalTipoInasistencia;
use Livewire\Livewire;
use Tests\Support\PersonalFalso;

test('muestra las cuatro tablas y busca por código o descripción', function () {
    config(['sirex.personal_modo' => 'consulta']);
    PersonalFalso::fila(PersonalOficina::class, ['codigo' => 72, 'subcodigo' => 0, 'nombre' => 'COMPUTOS', 'responsable' => 'PEREZ']);
    PersonalFalso::codigo(160, 'R', 'SEGURO');
    PersonalFalso::codigo(302, 'A', 'HIJO');
    PersonalFalso::fila(PersonalCategoria::class, ['categoria' => 18, 'basico' => 1234.5]);
    PersonalFalso::fila(PersonalTipoInasistencia::class, ['codigo' => 7, 'descripcion' => 'ENFERMEDAD']);

    Livewire::actingAs(PersonalFalso::usuario('personal_ver'))->test(Tablas::class)
        ->assertSee('COMPUTOS')->assertSee('PEREZ')->assertDontSee('SEGURO')
        ->set('tabla', 'codigos')->assertSee('SEGURO')->assertSee('Retención')->assertSee('HIJO')
        ->set('texto', 'hij')->assertSee('HIJO')->assertDontSee('SEGURO')
        ->set('texto', '160')->assertSee('SEGURO')->assertDontSee('HIJO')
        ->set('tabla', 'categorias')->assertSet('texto', '')->assertSee('1.234,50')
        ->set('tabla', 'inasistencias')->assertSee('ENFERMEDAD')
        ->set('tabla', 'users')->assertSet('tabla', 'oficinas')->assertSee('COMPUTOS');
});
