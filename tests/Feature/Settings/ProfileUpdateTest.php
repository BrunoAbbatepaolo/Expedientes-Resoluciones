<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Exceptions\ComponentNotFoundException;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings/profile')->assertOk();
});

test('los datos de la cuenta se muestran en solo lectura y no se pueden modificar', function () {
    $user = User::factory()->create([
        'nombre' => 'Ana',
        'apellido' => 'Gomez',
        'email' => 'ana@ipv.gob.ar',
        'legajo' => '456',
    ]);

    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertOk()
        ->assertSee('Ana Gomez')
        ->assertSee('ana@ipv.gob.ar')
        ->assertSee('456')
        ->assertSee('pedile a un administrador que lo corrija')
        ->assertDontSeeHtml('wire:model="nombre"')
        ->assertDontSeeHtml('wire:model="apellido"')
        ->assertDontSeeHtml('wire:model="email"');

    Volt::test('settings.profile')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->nombre)->toBe('Ana')
        ->and($user->apellido)->toBe('Gomez')
        ->and($user->email)->toBe('ana@ipv.gob.ar');
});

test('el perfil no muestra la opción de eliminar cuenta', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertOk()
        ->assertDontSee('Eliminar cuenta');
});

test('no se puede invocar la acción de autoeliminación de cuenta', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    expect(fn () => Volt::test('settings.delete-user-form')
        ->set('password', 'password')
        ->call('deleteUser'))
        ->toThrow(ComponentNotFoundException::class);

    expect($user->fresh())->not->toBeNull();
});

test('una foto en formato no soportado (.ico) se rechaza con aviso y sin romper la vista previa', function () {
    $this->actingAs(User::factory()->create());

    Volt::test('settings.profile')
        ->set('profilePhoto', UploadedFile::fake()->create('icono.ico', 10, 'image/x-icon'))
        ->assertHasErrors(['profilePhoto'])
        ->assertSee('Ese archivo no es una foto que podamos usar. Elegí una imagen en formato JPG, PNG o WebP.')
        ->assertSet('profilePhoto', null)
        ->assertOk();
});

test('una foto PNG válida se acepta y se previsualiza', function () {
    $this->actingAs(User::factory()->create());

    Volt::test('settings.profile')
        ->set('profilePhoto', UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')))
        ->assertHasNoErrors()
        ->assertSee('Vista previa de foto');
});

test('subir foto de perfil la muestra en el menú, borra la anterior al cambiarla y al eliminarla', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    Volt::test('settings.profile')
        ->set('profilePhoto', UploadedFile::fake()->createWithContent('foto1.png', $png))
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $primera = $user->fresh()->profile_photo_path;
    expect($primera)->not->toBeNull();
    Storage::disk('public')->assertExists($primera);

    $urlPrimera = Storage::disk('public')->url($primera);
    $this->get('/settings/profile')
        ->assertOk()
        ->assertSeeHtml('<img src="'.$urlPrimera.'" alt="'.$user->nombre.'"');

    Volt::test('settings.profile')
        ->set('profilePhoto', UploadedFile::fake()->createWithContent('foto2.png', $png))
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $segunda = $user->fresh()->profile_photo_path;
    expect($segunda)->not->toBeNull()->not->toBe($primera);
    Storage::disk('public')->assertMissing($primera);
    Storage::disk('public')->assertExists($segunda);

    Volt::test('settings.profile')
        ->call('deleteProfilePhoto')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing($segunda);
    expect($user->fresh()->profile_photo_path)->toBeNull();
});
