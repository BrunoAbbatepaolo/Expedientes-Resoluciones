<?php

use App\Models\Audit;
use App\Models\Oficina;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // La auditoría guarda request()->ip(): se prueba con un pedido real (pasa por el middleware TrustProxies).
    Route::get('/_prueba-ip', fn () => Audit::registrar(Oficina::factory()->create(), 'prueba')->ip_address);
});

afterEach(fn () => TrustProxies::flushState());

test('sin proxies configurados se usa la IP de la conexión y se ignora X-Forwarded-For', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Forwarded-For', '200.45.1.9')
        ->get('/_prueba-ip')->assertSeeText('10.0.0.1');
});

test('detrás de un proxy confiable se audita la IP real; desde otra IP no se cree en el encabezado', function () {
    TrustProxies::at(['10.0.0.1']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withHeader('X-Forwarded-For', '200.45.1.9')
        ->get('/_prueba-ip')->assertSeeText('200.45.1.9');
    $this->withServerVariables(['REMOTE_ADDR' => '190.1.1.1'])->withHeader('X-Forwarded-For', '200.45.1.9')
        ->get('/_prueba-ip')->assertSeeText('190.1.1.1');

    expect(Audit::where('event', 'prueba')->pluck('ip_address')->all())->toBe(['200.45.1.9', '190.1.1.1']);
});
