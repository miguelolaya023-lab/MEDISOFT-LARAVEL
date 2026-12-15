<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\PacientePermissionsSeeder;
use Database\Seeders\SecuritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class RolManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca05401_role_created_with_catalog_permissions_can_be_assigned_to_multiple_users(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->seed(PacientePermissionsSeeder::class);
        $permisos = Permiso::query()->whereIn('codigo', ['RF-008', 'RF-010', 'RF-011'])->pluck('id')->all();

        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'nombre' => 'Auxiliar Admisiones',
                'descripcion' => 'Gestión básica de pacientes',
                'permisos' => $permisos,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('roles.index'));

        $rol = Rol::query()->where('nombre', 'Auxiliar Admisiones')->firstOrFail();
        $this->assertEqualsCanonicalizing($permisos, $rol->permisos()->pluck('permisos.id')->all());
        $this->assertDatabaseHas('auditorias', [
            'accion' => 'ROL_CREADO',
            'entidad' => 'Rol',
            'registro_id' => $rol->id,
            'user_id' => $admin->id,
            'resultado' => 'EXITO',
        ]);

        $usuarioA = User::factory()->create();
        $usuarioB = User::factory()->create();
        $this->actingAs($admin)->patch(route('usuarios.assign-role', $usuarioA), ['rol_id' => $rol->id])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('usuarios.assign-role', $usuarioB), ['rol_id' => $rol->id])->assertSessionHasNoErrors();

        $this->assertSame($rol->id, $usuarioA->refresh()->rol_id);
        $this->assertSame($rol->id, $usuarioB->refresh()->rol_id);
        $this->assertTrue($usuarioA->tienePermiso('RF-008'));
        $this->assertTrue($usuarioB->tienePermiso('RF-011'));
    }

    public function test_ca05402_role_with_assigned_users_cannot_be_deleted(): void
    {
        $admin = User::factory()->administrator()->create();
        $rolEnUso = Rol::query()->where('nombre', 'Administrativo')->firstOrFail();
        User::factory()->create(['rol_id' => $rolEnUso->id]);

        $this->actingAs($admin)
            ->delete(route('roles.destroy', $rolEnUso))
            ->assertInvalid('rol');

        $this->assertModelExists($rolEnUso);
        $this->assertDatabaseMissing('auditorias', [
            'accion' => 'ROL_ELIMINADO',
            'entidad' => 'Rol',
            'registro_id' => $rolEnUso->id,
        ]);
    }

    public function test_ca05403_shared_permission_is_reused_without_duplication_and_preserved_on_unused_role_deletion(): void
    {
        $admin = User::factory()->administrator()->create();
        $permiso = Permiso::query()->where('codigo', 'RF-006')->firstOrFail();

        $this->actingAs($admin)->post(route('roles.store'), [
            'nombre' => 'Auditor Lectura',
            'descripcion' => 'Solo consulta',
            'permisos' => [$permiso->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('roles.store'), [
            'nombre' => 'Soporte Consulta',
            'descripcion' => 'Soporte temporal',
            'permisos' => [$permiso->id],
        ])->assertSessionHasNoErrors();

        $rolUno = Rol::query()->where('nombre', 'Auditor Lectura')->firstOrFail();
        $rolDos = Rol::query()->where('nombre', 'Soporte Consulta')->firstOrFail();

        $this->assertSame(1, Permiso::query()->where('codigo', 'RF-006')->count());
        $this->assertTrue($rolUno->permisos()->where('permisos.id', $permiso->id)->exists());
        $this->assertTrue($rolDos->permisos()->where('permisos.id', $permiso->id)->exists());

        $this->actingAs($admin)
            ->delete(route('roles.destroy', $rolDos))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('roles.index'));

        $this->assertModelMissing($rolDos);
        $this->assertModelExists($permiso);
        $this->assertTrue($rolUno->permisos()->where('permisos.id', $permiso->id)->exists());
        $this->assertDatabaseHas('auditorias', [
            'accion' => 'ROL_ELIMINADO',
            'entidad' => 'Rol',
            'registro_id' => $rolDos->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_ca05404_unauthorized_or_invalid_requests_are_rejected_without_partial_changes(): void
    {
        $this->seed(SecuritySeeder::class);
        $admin = User::factory()->administrator()->create();
        $sinPermiso = User::factory()->create(['cargo' => 'Administrador']);
        $rolExistente = Rol::query()->where('nombre', 'Administrativo')->firstOrFail();
        $rolesAntes = Rol::query()->count();

        $this->actingAs($sinPermiso)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($sinPermiso)->get(route('roles.create'))->assertForbidden();
        $this->actingAs($sinPermiso)->post(route('roles.store'), ['nombre' => 'Intento'])->assertForbidden();
        $this->actingAs($sinPermiso)->get(route('roles.edit', $rolExistente))->assertForbidden();
        $this->actingAs($sinPermiso)->put(route('roles.update', $rolExistente), ['nombre' => 'Cambio'])->assertForbidden();
        $this->actingAs($sinPermiso)->delete(route('roles.destroy', $rolExistente))->assertForbidden();

        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'nombre' => '   ',
                'permisos' => [999999],
            ])
            ->assertInvalid(['nombre', 'permisos.0']);

        $this->actingAs($admin)
            ->post(route('roles.store'), [
                'nombre' => 'administrativo',
                'permisos' => [],
            ])
            ->assertInvalid('nombre');

        $this->assertSame($rolesAntes, Rol::query()->count());
    }

    public function test_updating_role_cannot_remove_last_active_administration_permissions(): void
    {
        $admin = User::factory()->administrator()->create();
        $rolAdmin = $admin->rol()->firstOrFail();
        $permisosOriginales = $rolAdmin->permisos()->pluck('permisos.id')->all();
        $soloLectura = Permiso::query()->where('codigo', 'RF-006')->pluck('id')->all();

        $this->actingAs($admin)
            ->put(route('roles.update', $rolAdmin), [
                'nombre' => 'Administrador',
                'descripcion' => 'Intento sin privilegios',
                'permisos' => $soloLectura,
            ])
            ->assertInvalid('permisos');

        $this->assertEqualsCanonicalizing($permisosOriginales, $rolAdmin->refresh()->permisos()->pluck('permisos.id')->all());
        $this->assertTrue($admin->refresh()->puedeAdministrarUsuarios());
    }

    public function test_role_can_be_updated_and_audited_when_administration_is_preserved(): void
    {
        $admin = User::factory()->administrator()->create();
        $rol = Rol::query()->where('nombre', 'Administrativo')->firstOrFail();
        $permiso = Permiso::query()->where('codigo', 'RF-006')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('roles.update', $rol), [
                'nombre' => 'Administrativo Consultorio',
                'descripcion' => 'Operación administrativa diaria',
                'permisos' => [$permiso->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('roles.index'));

        $this->assertSame('Administrativo Consultorio', $rol->refresh()->nombre);
        $this->assertSame([$permiso->id], $rol->permisos()->pluck('permisos.id')->all());
        $this->assertDatabaseHas('auditorias', [
            'accion' => 'ROL_ACTUALIZADO',
            'entidad' => 'Rol',
            'registro_id' => $rol->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_failed_audit_rolls_back_role_creation_and_index_uses_no_store_headers(): void
    {
        $admin = User::factory()->administrator()->create();

        $response = $this->actingAs($admin)->get(route('roles.index'))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        Auditoria::creating(function (): void {
            throw new RuntimeException('Fallo de auditoría simulado');
        });

        try {
            $this->actingAs($admin)->post(route('roles.store'), [
                'nombre' => 'Rol Revertido',
                'descripcion' => 'No debe persistir',
            ])->assertStatus(500);

            $this->assertDatabaseMissing('roles', ['nombre' => 'Rol Revertido']);
        } finally {
            Auditoria::flushEventListeners();
        }
    }
}
