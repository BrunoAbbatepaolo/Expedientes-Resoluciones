<?php

use App\Livewire\Admin\PanelAdmin;
use App\Livewire\Detalles;
use App\Models\Audit;
use App\Models\Expediente;
use App\Models\Oficina;
use App\Models\Pase;
use App\Models\Permiso;
use App\Models\User;
use App\Support\Csv;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\MitivFalso;

test('las planillas neutralizan lo que Excel tomaría como fórmula', function () {
    expect(Csv::celda('=1+1'))->toBe("'=1+1")
        ->and(Csv::celda('+54 381'))->toBe("'+54 381")
        ->and(Csv::celda("\tcmd"))->toBe("'\tcmd")
        ->and(Csv::celda("\rcmd"))->toBe("'\rcmd")
        ->and(Csv::celda('Perez'))->toBe('Perez')
        ->and(Csv::celda(12))->toBe(12);
});

test('la auditoría no guarda claves ni campos ocultos del modelo', function () {
    $modelo = new class extends Model
    {
        use Auditable;

        protected $hidden = ['token_api'];
    };
    $modelo->id = 7;

    $modelo->recordAudit('updated', ['password' => 'hash-viejo', 'token_api' => 'abc', 'nombre' => 'A'], ['remember_token' => 'zzz', 'nombre' => 'B']);

    $registro = Audit::latest('id')->first();
    expect(json_encode($registro->toArray()))->not->toContain('hash-viejo')->not->toContain('abc')->not->toContain('zzz')
        ->and($registro->new_values)->toBe(['nombre' => 'B']);
});

test('el panel Admin oculta claves aunque ya estén guardadas en un registro viejo', function () {
    $admin = User::factory()->create();
    Permiso::create(['user_id' => $admin->id, 'nombre' => 'admin_ver']);
    $viejo = Audit::create(['auditable_type' => User::class, 'auditable_id' => 1, 'event' => 'updated', 'old_values' => ['password' => 'HASH-EXPUESTO', 'nombre' => 'X'], 'new_values' => [], 'ip_address' => '10.0.0.1']);

    Livewire::actingAs($admin)->test(PanelAdmin::class)
        ->call('irA', 'auditoria')
        ->call('alternar', $viejo->id)
        ->assertDontSee('HASH-EXPUESTO');
});

test('crear, cambiar y borrar un pase de SiRex queda en la auditoría', function () {
    $pase = Pase::factory()->create();
    $pase->update(['observacion' => 'cambiada']);
    $id = $pase->id;
    $pase->delete();

    $eventos = Audit::where('auditable_type', Pase::class)->where('auditable_id', $id)->pluck('event')->all();

    expect($eventos)->toContain('created', 'updated', 'deleted');
});

test('la página 404 tiene el diseño animado y vuelve al login para invitados', function () {
    $this->get('/esta-ruta-no-existe')->assertNotFound()->assertSee('Página no encontrada')->assertSee('sirex-403-candado', false);
});

test('auditoría en mysql_admin: rollback no deja registro y commit sí lo deja', function () {
    $oficina = Oficina::factory()->create();

    try {
        DB::connection('mysql_admin')->transaction(function () use ($oficina) {
            Expediente::factory()->create(['oficina_id' => $oficina->id, 'num_exp' => '100/440-2026']);

            throw new RuntimeException('falla');
        });
    } catch (RuntimeException) {
    }

    expect(Audit::where('auditable_type', Expediente::class)->count())->toBe(0);

    DB::connection('mysql_admin')->transaction(function () use ($oficina) {
        Expediente::factory()->create(['oficina_id' => $oficina->id, 'num_exp' => '101/440-2026']);
    });

    expect(Audit::where('auditable_type', Expediente::class)->where('event', 'created')->count())->toBe(1);
});

test('un rollback en otra base no se lleva la auditoría de un cambio que sí quedó guardado', function () {
    $oficina = Oficina::factory()->create();

    // Transacción en la base principal (donde está la tabla audits) que falla; adentro se crea un expediente en
    // mysql_admin, sin transacción propia: ese expediente queda guardado y su auditoría tiene que quedar.
    try {
        DB::transaction(function () use ($oficina) {
            Expediente::factory()->create(['oficina_id' => $oficina->id, 'num_exp' => '300/440-2026']);

            throw new RuntimeException('falla en la otra base');
        });
    } catch (RuntimeException) {
    }

    $exp = Expediente::where('num_exp', '300/440-2026')->first();
    expect($exp)->not->toBeNull()
        ->and(Audit::where('auditable_type', Expediente::class)->where('auditable_id', $exp->id)->where('event', 'created')->count())->toBe(1);
});

test('con transacciones en dos bases, la auditoría espera la de la base del cambio', function () {
    $oficina = Oficina::factory()->create();

    // El cambio está en mysql_admin (falla y se deshace) dentro de una transacción de la base principal que se
    // confirma: no tiene que quedar auditoría de un expediente que no existe.
    DB::transaction(function () use ($oficina) {
        try {
            DB::connection('mysql_admin')->transaction(function () use ($oficina) {
                Expediente::factory()->create(['oficina_id' => $oficina->id, 'num_exp' => '301/440-2026']);

                throw new RuntimeException('falla');
            });
        } catch (RuntimeException) {
        }
    });

    expect(Expediente::where('num_exp', '301/440-2026')->exists())->toBeFalse()
        ->and(Audit::where('auditable_type', Expediente::class)->count())->toBe(0);
});

test('al editar guarda solo los campos modificados en old_values y new_values y sin transacción abierta se graba igual', function () {
    MitivFalso::crear();
    $oficina = Oficina::factory()->create();
    $user = User::factory()->create();
    Permiso::setOficinaAsignada($user->id, $oficina->id);
    Permiso::create(['user_id' => $user->id, 'nombre' => 'expediente_ver']);
    Permiso::create(['user_id' => $user->id, 'nombre' => 'admin_ver']);

    $exp = Expediente::factory()->create([
        'oficina_id' => $oficina->id,
        'num_exp' => '200/440-2026',
        'asunto' => 'Asunto Original',
        'causante' => 'GARCIA, ANA',
    ]);

    $exp->update(['asunto' => 'Asunto Modificado']);

    $edicion = Audit::where('auditable_type', Expediente::class)
        ->where('auditable_id', $exp->id)
        ->where('event', 'updated')
        ->sole();

    expect($edicion->old_values)->toBe(['asunto' => 'Asunto Original'])
        ->and($edicion->new_values)->toBe(['asunto' => 'Asunto Modificado'])
        ->and($edicion->old_values)->not->toHaveKey('causante')
        ->and($edicion->old_values)->not->toHaveKey('num_exp');

    Livewire::actingAs($user)->test(Detalles::class, ['id' => $exp->id])
        ->assertSee('Asunto Original')
        ->assertSee('Asunto Modificado');

    Livewire::actingAs($user)->test(PanelAdmin::class)
        ->call('irA', 'auditoria')
        ->call('alternar', $edicion->id)
        ->assertSee('Asunto Original')
        ->assertSee('Asunto Modificado');
});

test('no carga fuentes externas desde fonts.bunny.net', function () {
    $this->get('/login')
        ->assertOk()
        ->assertDontSee('fonts.bunny.net', false);
});
