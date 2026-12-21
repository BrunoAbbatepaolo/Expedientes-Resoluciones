<?php

use App\Livewire\CrearResolucion;
use App\Livewire\Resoluciones;
use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Resolucion;
use App\Models\ResolucionArchivo;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

function usuarioDeOficina(Oficina $oficina, array $permisos): User
{
    $user = User::factory()->create();
    Permiso::setOficinaAsignada($user->id, $oficina->id);

    foreach ($permisos as $permiso) {
        Permiso::create(['user_id' => $user->id, 'nombre' => $permiso]);
    }

    return $user;
}

function resolucionConArchivo(Oficina $oficina): ResolucionArchivo
{
    Storage::disk('local')->put('resoluciones/r1.pdf', '%PDF-1.4 prueba');
    $resolucion = Resolucion::factory()->create(['oficina_id' => $oficina->id]);

    return ResolucionArchivo::create([
        'resolucion_id' => $resolucion->id,
        'nombre_original' => 'dni.pdf',
        'nombre_archivo' => 'r1.pdf',
        'ruta' => 'resoluciones/r1.pdf',
        'tipo' => 'application/pdf',
        'tamano' => 15,
    ]);
}

beforeEach(fn () => Storage::fake('local'));

test('un usuario de la misma oficina puede ver el PDF', function () {
    $oficina = Oficina::factory()->create();
    $archivo = resolucionConArchivo($oficina);

    $this->actingAs(usuarioDeOficina($oficina, ['resolucion_ver']))
        ->get(route('resoluciones.archivo', $archivo))
        ->assertOk();
});

test('un usuario de otra oficina no puede ver el PDF', function () {
    $archivo = resolucionConArchivo(Oficina::factory()->create());

    $this->actingAs(usuarioDeOficina(Oficina::factory()->create(), ['resolucion_ver']))
        ->get(route('resoluciones.archivo', $archivo))
        ->assertForbidden();
});

test('sin permiso resolucion_ver no se puede ver el PDF', function () {
    $oficina = Oficina::factory()->create();
    $archivo = resolucionConArchivo($oficina);

    $this->actingAs(usuarioDeOficina($oficina, []))
        ->get(route('resoluciones.archivo', $archivo))
        ->assertForbidden();
});

test('la vista previa solo sirve archivos de la sesión propia', function () {
    $oficina = Oficina::factory()->create();
    Storage::disk('local')->put('temp/t1.pdf', '%PDF-1.4');

    $this->actingAs(usuarioDeOficina($oficina, ['resolucion_editar']))
        ->withSession(['archivos_pdf_resolucion' => ['pestanaA' => ['temp/t1.pdf']]])
        ->get(route('resoluciones.descargarPdf', ['pestanaA', 0]))
        ->assertOk();

    $this->actingAs(usuarioDeOficina($oficina, ['resolucion_editar']))
        ->withSession(['archivos_pdf_resolucion' => []])
        ->get(route('resoluciones.descargarPdf', ['pestanaA', 0]))
        ->assertNotFound();
});

test('lista de resoluciones muestra enlaces a todos los adjuntos', function () {
    MitivFalso::crear();
    $oficina = Oficina::factory()->create();
    $user = usuarioDeOficina($oficina, ['resolucion_ver']);

    $conTipo = Resolucion::factory()->create([
        'oficina_id' => $oficina->id,
        'tipo' => 'Cancelaciones',
        'numero_exp' => '1234/440-2026',
    ]);
    $a1 = ResolucionArchivo::create(['resolucion_id' => $conTipo->id, 'nombre_original' => 'uno.pdf', 'nombre_archivo' => 'a1.pdf', 'ruta' => 'resoluciones/a1.pdf', 'tipo' => 'application/pdf', 'tamano' => 10]);
    $a2 = ResolucionArchivo::create(['resolucion_id' => $conTipo->id, 'nombre_original' => 'dos.pdf', 'nombre_archivo' => 'a2.pdf', 'ruta' => 'resoluciones/a2.pdf', 'tipo' => 'application/pdf', 'tamano' => 10]);

    $sinTipo = Resolucion::factory()->create([
        'oficina_id' => $oficina->id,
        'tipo' => null,
        'numero_exp' => '1235/440-2026',
    ]);
    $b1 = ResolucionArchivo::create(['resolucion_id' => $sinTipo->id, 'nombre_original' => 'principal.pdf', 'nombre_archivo' => 'b1.pdf', 'ruta' => 'resoluciones/b1.pdf', 'tipo' => 'application/pdf', 'tamano' => 10]);
    $b2 = ResolucionArchivo::create(['resolucion_id' => $sinTipo->id, 'nombre_original' => 'anexo.pdf', 'nombre_archivo' => 'b2.pdf', 'ruta' => 'resoluciones/b2.pdf', 'tipo' => 'application/pdf', 'tamano' => 10]);

    Livewire::actingAs($user)->test(Resoluciones::class)
        ->assertSeeHtml(route('resoluciones.archivo', $a1))
        ->assertSeeHtml(route('resoluciones.archivo', $a2))
        ->assertSee('uno.pdf')
        ->assertSee('dos.pdf')
        ->assertSeeHtml(route('resoluciones.archivo', $b1))
        ->assertSeeHtml(route('resoluciones.archivo', $b2))
        ->assertSee('anexo.pdf');
});

test('cada pestaña de CrearResolucion tiene su propia lista de vistas previas', function () {
    $oficina = Oficina::factory()->create();
    $editor = usuarioDeOficina($oficina, ['resolucion_editar']);
    Storage::disk('local')->put('temp/de-otra-pestana.pdf', '%PDF-1.4 A');
    $this->withSession(['archivos_pdf_resolucion' => ['pestanaA' => ['temp/de-otra-pestana.pdf']]]);

    $nueva = Livewire::actingAs($editor)->test(CrearResolucion::class, ['tipo' => 'Cancelaciones']);
    $token = $nueva->get('adjuntosToken');

    expect($token)->not->toBe('')->not->toBe('pestanaA');

    // La pestaña nueva no ve el PDF de la otra en su posición 0…
    $this->actingAs($editor)->get(route('resoluciones.descargarPdf', [$token, 0]))->assertNotFound();
    // …y la otra pestaña lo sigue viendo: abrir una pestaña nueva no le borra nada.
    Storage::disk('local')->assertExists('temp/de-otra-pestana.pdf');
    $this->actingAs($editor)->get(route('resoluciones.descargarPdf', ['pestanaA', 0]))->assertOk();
});

test('la limpieza programada borra los PDFs temporales con más de 2 horas sin uso', function () {
    Storage::fake('local');
    $disco = Storage::disk('local');
    $disco->put('temp/viejo.pdf', '%PDF-1.4');
    $disco->put('temp/reciente.pdf', '%PDF-1.4');
    $disco->put('resoluciones/guardada.pdf', '%PDF-1.4');
    $hace3h = now()->subHours(3)->getTimestamp();
    touch($disco->path('temp/viejo.pdf'), $hace3h);
    touch($disco->path('resoluciones/guardada.pdf'), $hace3h);

    $this->artisan('resoluciones:limpiar-temporales')->assertSuccessful();

    $disco->assertMissing('temp/viejo.pdf');
    $disco->assertExists('temp/reciente.pdf');
    $disco->assertExists('resoluciones/guardada.pdf');
});

test('abrir la vista previa renueva el plazo de 2 horas del PDF temporal', function () {
    Storage::fake('local');
    $oficina = Oficina::factory()->create();
    $editor = usuarioDeOficina($oficina, ['resolucion_editar']);
    $disco = Storage::disk('local');
    $disco->put('temp/en-uso.pdf', '%PDF-1.4');
    touch($disco->path('temp/en-uso.pdf'), now()->subHours(3)->getTimestamp());

    $this->actingAs($editor)
        ->withSession(['archivos_pdf_resolucion' => ['pestanaA' => ['temp/en-uso.pdf']]])
        ->get(route('resoluciones.descargarPdf', ['pestanaA', 0]))
        ->assertOk();

    clearstatcache();
    $this->artisan('resoluciones:limpiar-temporales')->assertSuccessful();

    $disco->assertExists('temp/en-uso.pdf');
});
