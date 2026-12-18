<?php

use App\Models\Oficina;
use App\Models\Permiso;
use App\Models\Task;
use App\Models\User;
use Livewire\Volt\Volt;

test('usuario sin oficina asignada ve el calendario vacío con aviso y no puede operar tareas', function () {
    $user = User::factory()->create();

    $oficina = Oficina::factory()->create();
    Task::create([
        'oficina_id' => $oficina->id,
        'title' => 'Tarea ajena',
        'due_date' => now()->toDateString(),
        'color' => 'blue',
        'assigned_to' => 'Alguien',
        'created_by' => $user->id,
        'user_id' => $user->id,
        'is_completed' => false,
    ]);

    $this->actingAs($user);

    Volt::test('dashboard-calendar')
        ->assertSee('No tenés una oficina asignada')
        ->assertDontSee('Tarea ajena')
        ->assertDontSee('Mes anterior')
        ->assertDontSee('openModal');

    Volt::test('dashboard-calendar')
        ->call('openModal', now()->toDateString())
        ->assertForbidden();

    Volt::test('dashboard-calendar')
        ->set('taskTitle', 'Nueva')
        ->set('taskDate', now()->toDateString())
        ->set('taskAssignedTo', 'Alguien')
        ->call('saveTask')
        ->assertForbidden();
});

test('crear tarea guarda oficina_id y user_id del usuario activo', function () {
    $oficina = Oficina::factory()->create();
    $user = User::factory()->create();
    Permiso::setOficinaAsignada($user->id, $oficina->id);

    $this->actingAs($user);

    Volt::test('dashboard-calendar')
        ->call('openModal', now()->toDateString())
        ->set('taskTitle', 'Revisar expediente')
        ->set('taskDescription', 'Control mensual')
        ->set('taskColor', 'blue')
        ->set('taskAssignedTo', $user->name)
        ->call('saveTask')
        ->assertHasNoErrors();

    $tarea = Task::where('title', 'Revisar expediente')->first();

    expect($tarea)->not->toBeNull()
        ->and((int) $tarea->oficina_id)->toBe($oficina->id)
        ->and((int) $tarea->user_id)->toBe($user->id)
        ->and((int) $tarea->created_by)->toBe($user->id);
});

test('usuario de oficina A solo ve sus tareas y recibe 403 al operar tareas de oficina B o sin oficina', function () {
    $oficinaA = Oficina::factory()->create();
    $oficinaB = Oficina::factory()->create();

    $userA = User::factory()->create();
    Permiso::setOficinaAsignada($userA->id, $oficinaA->id);

    $userB = User::factory()->create();
    Permiso::setOficinaAsignada($userB->id, $oficinaB->id);

    $hoy = now()->toDateString();

    $tareaA = Task::create([
        'oficina_id' => $oficinaA->id,
        'title' => 'Tarea oficina A',
        'due_date' => $hoy,
        'color' => 'blue',
        'assigned_to' => $userA->name,
        'created_by' => $userA->id,
        'user_id' => $userA->id,
        'is_completed' => false,
    ]);

    $tareaB = Task::create([
        'oficina_id' => $oficinaB->id,
        'title' => 'Tarea oficina B',
        'due_date' => $hoy,
        'color' => 'red',
        'assigned_to' => $userB->name,
        'created_by' => $userB->id,
        'user_id' => $userB->id,
        'is_completed' => false,
    ]);

    $tareaVieja = Task::create([
        'oficina_id' => null,
        'title' => 'Tarea vieja sin oficina',
        'due_date' => $hoy,
        'color' => 'yellow',
        'assigned_to' => 'Alguien',
        'created_by' => $userB->id,
        'user_id' => $userB->id,
        'is_completed' => false,
    ]);

    $this->actingAs($userA);

    Volt::test('dashboard-calendar')
        ->assertSee('Tarea oficina A')
        ->assertDontSee('Tarea oficina B')
        ->assertDontSee('Tarea vieja sin oficina');

    foreach ([$tareaB, $tareaVieja] as $ajena) {
        Volt::test('dashboard-calendar')
            ->call('openModal', null, $ajena->id)
            ->assertForbidden();

        Volt::test('dashboard-calendar')
            ->call('toggleCompletion', $ajena->id)
            ->assertForbidden();

        Volt::test('dashboard-calendar')
            ->call('deleteTask', $ajena->id)
            ->assertForbidden();

        expect($ajena->fresh())
            ->not->toBeNull()
            ->and($ajena->fresh()->is_completed)->toBeFalse();
    }

    // Sobre su propia tarea sí puede operar
    Volt::test('dashboard-calendar')
        ->call('openModal', null, $tareaA->id)
        ->assertOk()
        ->set('isEditing', true)
        ->set('taskTitle', 'Tarea oficina A editada')
        ->call('saveTask')
        ->assertHasNoErrors();

    expect($tareaA->fresh()->title)->toBe('Tarea oficina A editada');
});

test('la migración asigna a Cómputos las tareas existentes sin oficina y completa user_id', function () {
    $legal = Oficina::factory()->create(['nombre' => 'LEGAL']);
    $computos = Oficina::factory()->create(['nombre' => 'DPTO. COMPUTOS']);

    $creador = User::factory()->create();
    Permiso::setOficinaAsignada($creador->id, $computos->id);

    $hoy = now()->toDateString();

    $tareaVieja = Task::create([
        'oficina_id' => null,
        'title' => 'Tarea histórica',
        'due_date' => $hoy,
        'color' => 'blue',
        'assigned_to' => $creador->name,
        'created_by' => $creador->id,
        'user_id' => null,
        'is_completed' => false,
    ]);

    $tareaLegal = Task::create([
        'oficina_id' => $legal->id,
        'title' => 'Tarea de Legal',
        'due_date' => $hoy,
        'color' => 'red',
        'assigned_to' => 'Alguien',
        'created_by' => $creador->id,
        'user_id' => $creador->id,
        'is_completed' => false,
    ]);

    $migracion = require database_path('migrations/2026_12_18_100100_asignar_oficina_computos_a_tareas_existentes.php');
    $migracion->up();

    expect($tareaVieja->fresh())
        ->oficina_id->toBe($computos->id)
        ->and((int) $tareaVieja->fresh()->user_id)->toBe($creador->id);

    expect((int) $tareaLegal->fresh()->oficina_id)->toBe($legal->id);

    $this->actingAs($creador);

    Volt::test('dashboard-calendar')
        ->assertSee('Tarea histórica')
        ->assertDontSee('Tarea de Legal');
});
