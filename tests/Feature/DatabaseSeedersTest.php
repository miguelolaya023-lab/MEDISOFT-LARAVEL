<?php

namespace Tests\Feature;

use App\Models\DisponibilidadMedica;
use App\Models\Eps;
use App\Models\Paciente;
use App\Models\Permiso;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoMedisoftSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_all_60_permissions_and_base_roles_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(60, Permiso::query()->count());
        $this->assertSame(3, Rol::query()->count());

        $adminRol = Rol::query()->where('nombre', 'Administrador')->firstOrFail();
        $this->assertTrue($adminRol->permisos()->where('codigo', 'RF-054')->exists());
        $this->assertTrue($adminRol->permisos()->where('codigo', 'RF-063')->exists());
    }

    public function test_demo_seeder_prepares_fictional_accounts_availability_and_clinical_catalog_idempotently(): void
    {
        $this->seed(DemoMedisoftSeeder::class);
        $this->seed(DemoMedisoftSeeder::class);

        $admin = User::query()->where('email', 'admin.demo@medisoft.local')->firstOrFail();
        $medico = User::query()->where('email', 'medico.demo@medisoft.local')->firstOrFail();
        $administrativo = User::query()->where('email', 'adminis.demo@medisoft.local')->firstOrFail();
        $inactivo = User::query()->where('email', 'inactivo.demo@medisoft.local')->firstOrFail();

        $this->assertTrue($admin->puedeAdministrarUsuarios());
        $this->assertTrue($admin->tienePermiso('RF-063'));
        $this->assertNotNull($medico->medico);
        $this->assertTrue($medico->tienePermiso('RF-028'));
        $this->assertTrue($administrativo->tienePermiso('RF-024'));
        $this->assertFalse($inactivo->estaActivo());

        $this->assertGreaterThanOrEqual(10, DisponibilidadMedica::query()->where('medico_id', $medico->medico->id)->count());
        $this->assertSame(2, Eps::query()->count());
        $this->assertSame(3, Paciente::query()->count());
        $this->assertSame(2, RemisionEps::query()->count());
    }
}
