<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    foreach ([419, 429, 500, 503] as $codigo) {
        Route::get("/_error/$codigo", fn () => abort($codigo))->middleware('web');
    }
});

test('404 y 403 con el diseño de SiRex, con y sin sesión', function () {
    $this->get('/no-existe')->assertNotFound()->assertSee('Página no encontrada')->assertSee('Ir a iniciar sesión');
    $this->actingAs(User::factory()->create())->get('/no-existe')->assertNotFound()->assertSee('Volver al panel');
});

test('sesión vencida y demasiados pedidos, en español', function () {
    $this->get('/_error/419')->assertStatus(419)->assertSee('Tu sesión venció')->assertSee('Volver a cargar');
    $this->get('/_error/429')->assertStatus(429)->assertSee('Demasiados pedidos seguidos');
});

test('500 y 503 no usan el layout (se ven aunque falle la base) ni muestran detalles', function () {
    config(['app.debug' => false]);

    $this->get('/_error/500')->assertStatus(500)->assertSee('Algo salió mal')
        ->assertDontSee('vite', false)->assertDontSee('Stack trace')->assertDontSee('livewire', false);
    $this->get('/_error/503')->assertStatus(503)->assertSee('SiRex está en mantenimiento');
});

test('419: "Volver a cargar" no lleva a otro sitio aunque el Referer sea externo', function () {
    $this->withHeader('Referer', 'https://sitio-falso.example/login')->get('/_error/419')
        ->assertStatus(419)->assertDontSee('sitio-falso.example')->assertSee(route('login'));
});
