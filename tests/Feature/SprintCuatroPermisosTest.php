<?php

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\SecuritySeeder;
use Database\Seeders\SprintCuatroPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SprintCuatroPermisosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::getDatabaseName());
    }

    public function test_matriz_v3_repetible_preserva_asignaciones_previas_y_limita_cada_operacion(): void
    {
        $this->seed(SecuritySeeder::class);
        $previos = DB::table('permiso_rol')->count();
        $this->seed(SprintCuatroPermissionsSeeder::class);
        $this->seed(SprintCuatroPermissionsSeeder::class);
        $this->assertSame($previos + 30, DB::table('permiso_rol')->count());
        $modulos = [
            'pagos-particulares.anulaciones', 'cuotas.liquidaciones', 'cuotas.recaudos', 'recaudos.comprobantes',
            'recaudos.consultas', 'recaudos.anulaciones', 'tramites-eps.creacion', 'tramites-eps.soportes',
            'tramites-eps.radicaciones', 'tramites-eps.estados',
        ];
        $codigos = array_map(static fn (int $numero): string => sprintf('RF-%03d', $numero), range(37, 46));
        foreach (['Administrador', 'Médico', 'Administrativo'] as $nombre) {
            $this->assertSame($codigos, Rol::where('nombre', $nombre)->sole()->permisos()->whereIn('codigo', $codigos)->orderBy('codigo')->pluck('codigo')->all());
        }

        $rol = Rol::create(['nombre' => 'Solo un permiso de prueba']);
        $actor = User::factory()->for($rol)->create();
        foreach ($codigos as $indice => $codigo) {
            $rol->permisos()->sync([Permiso::where('codigo', $codigo)->sole()->id]);
            $menu = $this->actingAs($actor)->get(route('dashboard'))->assertOk();
            foreach ($modulos as $i => $modulo) {
                $url = route($modulo.'.index');
                if ($i === $indice) {
                    $menu->assertSee($url);
                } else {
                    $menu->assertDontSee($url);
                    $this->get($url)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
                }
            }
        }
    }
}
