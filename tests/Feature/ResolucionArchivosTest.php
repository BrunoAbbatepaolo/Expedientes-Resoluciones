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
        ->withSession(['archivos_pdf_resolucion' => ['temp/t1.pdf']])
        ->get(route('resoluciones.descargarPdf', 0))
        ->assertOk();

    $this->actingAs(usuarioDeOficina($oficina, ['resolucion_editar']))
        ->withSession(['archivos_pdf_resolucion' => []])
        ->get(route('resoluciones.descargarPdf', 0))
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

test('abrir CrearResolucion limpia archivos_pdf_resolucion previos de la sesión', function () {
    $oficina = Oficina::factory()->create();
    $editor = usuarioDeOficina($oficina, ['resolucion_editar']);
    Storage::disk('local')->put('temp/viejo.pdf', '%PDF-1.4');

    $this->withSession(['archivos_pdf_resolucion' => ['temp/viejo.pdf']]);

    Livewire::actingAs($editor)->test(CrearResolucion::class, ['tipo' => 'Cancelaciones']);

    expect(session('archivos_pdf_resolucion'))->toBeNull();

    $this->actingAs($editor)
        ->get(route('resoluciones.descargarPdf', 0))
        ->assertNotFound();
});
