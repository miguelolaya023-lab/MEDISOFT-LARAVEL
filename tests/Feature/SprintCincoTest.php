<?php

namespace Tests\Feature;

use App\Models\AtencionMedica;
use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\Departamento;
use App\Models\Eps;
use App\Models\Liquidacion;
use App\Models\Municipio;
use App\Models\Paciente;
use App\Models\PagoParticular;
use App\Models\Permiso;
use App\Models\RecaudoCuotaModeradora;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use App\Services\ConsultarInformes;
use Database\Seeders\PacientePermissionsSeeder;
use Database\Seeders\SecuritySeeder;
use Database\Seeders\SprintCincoPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PreparaTramitesEps;
use Tests\Concerns\UsaMysqlSprintCinco;
use Tests\TestCase;

class SprintCincoTest extends TestCase
{
    use PreparaTramitesEps, UsaMysqlSprintCinco;

    public function test_ficha_radicado_ambiguo_y_listado_por_creacion(): void
    {
        $actor = $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $pendiente = $this->tramiteCreado($actor);
        $url = route('tramites-eps.consulta');
        $lista = route('tramites-eps.listado');
        $this->get($url.'?numero_tramite='.$pendiente->numero_tramite)->assertOk()->assertSee('PENDIENTE')->assertDontSee('Radicación simulada');
        foreach ([1, 2] as $i) {
            $t = $this->tramiteCreado($actor);
            $this->postJson(route('tramites-eps.soportes.store', $t), $this->datosSoporte())->assertRedirect();
            $this->postJson(route('tramites-eps.radicaciones.store', $t), $this->datosRadicado('000a'))->assertRedirect();
        }
        $this->get($url.'?numero_radicado=000a')->assertSee('Selecciona la EPS')->assertDontSee($t->numero_tramite);
        $this->get($url.'?numero_radicado=000a&eps_id='.$t->eps_id)->assertSee($t->numero_tramite)->assertSee('000A')->assertSee('Descargar');
        $this->get($url.'?numero_radicado=000a&numero_tramite='.$pendiente->numero_tramite)->assertUnprocessable();
        $this->get($url.'?numero_radicado=000b')->assertSee('No se encontraron trámites');
        $this->get($lista.'?estado=PENDIENTE')->assertOk()->assertSee($pendiente->numero_tramite)->assertDontSee($t->numero_tramite)->assertSee('Ver ficha');
        $dia = now('America/Bogota')->toDateString();
        $this->get($lista."?fecha_inicial=$dia&fecha_final=$dia")->assertSee($t->numero_tramite)->assertSee($pendiente->numero_tramite)->assertViewHas('filas', fn ($p) => $p->total() === 3 && $p->last()[4] === '');
        $this->get($lista.'?fecha_final='.$dia)->assertUnprocessable();
        $this->get($url.'?numero_radicado=***')->assertUnprocessable();
        $this->assertDatabaseCount('tramites_cobro_eps', 3);
        $t->update(['fecha_creacion' => now()->subDays(3)]);
        $this->get($lista."?fecha_inicial=$dia&fecha_final=$dia")->assertDontSee($t->numero_tramite);
        $this->get(route('informes.tramites', $this->periodo()))->assertDontSee($t->numero_tramite);
        $actor->rol->permisos()->sync([Permiso::where('codigo', 'RF-047')->sole()->id]);
        $this->get($url.'?numero_tramite='.$t->numero_tramite)->assertOk()->assertDontSee('Descargar')->assertDontSee('Autorización ficticia.pdf');
        $this->get(route('tramites-eps.soportes.download', [$t, $t->soportes->sole()]))->assertForbidden();
    }

    private function periodo(): array
    {
        $hoy = now('America/Bogota')->toDateString();

        return ['fecha_inicial' => $hoy, 'fecha_final' => $hoy];
    }

    public function test_atenciones_historicas_limites_locales_y_cancelacion(): void
    {
        $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $dia = now('America/Bogota')->startOfDay()->utc();
        foreach ([-1, 0, 86399, 86400] as $segundos) {
            $a = AtencionMedica::factory()->create(['fecha_hora_inicio' => $dia->copy()->addSeconds($segundos)]);
            $a->cita->forceFill(['tipo_paciente_al_agendar' => 'EPS'])->save();
            $a->cita->paciente->update(['tipo_paciente' => 'PARTICULAR']);
        }
        Cita::factory()->create(['estado' => 'CANCELADA']);
        $filas = $this->get(route('informes.atenciones', $this->periodo() + ['tipo_paciente' => 'EPS']))->assertOk()->assertDontSee('diagnostico')->viewData('filas');
        $this->assertSame(2, $filas->total());
        $this->assertSame(['EPS', 'PARTICULAR', 'EN_CURSO'], array_slice($filas->first(), 2));
        $this->get(route('informes.atenciones', $this->periodo() + ['tipo_paciente' => 'PARTICULAR']))->assertSee('No se encontraron resultados');
    }

    public function test_remisiones_historicas_y_filtros_de_eps_y_estado(): void
    {
        $actor = $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        foreach (['Uno', 'Dos'] as $nombre) {
            $eps = Eps::factory()->create(['nombre' => $nombre]);
            $t = $this->tramiteCreado($actor, $eps);
            $t->liquidacion->atencion->cita->remision->update(['numero_remision' => '00078']);
            $eps->update(['estado' => 'INACTIVA']);
            RecaudoCuotaModeradora::factory()->for($t->liquidacion, 'liquidacion')->create();
        }
        RemisionEps::factory()->create(['fecha_remision' => '2020-01-01', 'numero_remision' => 'ANTERIOR']);
        $this->get(route('informes.remisiones', $this->periodo()))->assertOk()->assertSee('Uno ·')->assertSee('Dos ·')->assertDontSee('ANTERIOR')->assertViewHas('filas', fn ($p) => $p->total() === 2 && $p->first()[0] === $p->last()[0]);
        $this->get(route('informes.tramites', $this->periodo() + ['eps_id' => $eps->id, 'estado' => 'PENDIENTE']))->assertSee($t->numero_tramite)->assertViewHas('filas', fn ($p) => $p->total() === 1 && $p->first()[4] === '');
        $this->get(route('informes.tramites', $this->periodo() + ['eps_id' => $eps->id, 'estado' => 'CERRADO']))->assertDontSee($t->numero_tramite);
        $this->get(route('informes.recaudos', $this->periodo() + ['eps_id' => $eps->id]))->assertViewHas('total', '10000.00')->assertViewHas('filas', fn ($p) => $p->total() === 1);
    }

    private function pagos(int $cantidad): void
    {
        for ($i = 0; $i <= $cantidad; $i++) {
            $valor = ['0.10', '0.20', '0.30', '60000.00'][$i] ?? '10000.00';
            $a = AtencionMedica::factory()->create(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()]);
            $l = Liquidacion::create(['atencion_medica_id' => $a->id, 'modalidad' => 'PARTICULAR', 'valor_total' => $valor, 'fecha_liquidacion' => now(), 'creado_por' => auth()->id()]);
            if ($i < $cantidad) {
                PagoParticular::factory()->for($l, 'liquidacion')->create(['valor_pagado' => $valor]);
            }
        }
    }

    public function test_pagos_decimales_con_dos_paginas_y_una_liquidacion_impaga(): void
    {
        $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $this->pagos(21);
        foreach ([1, 2] as $pagina) {
            $this->get(route('informes.ingresos', $this->periodo() + ['page' => $pagina]))->assertOk()->assertViewHas('total', '230000.60')->assertViewHas('filas', fn ($p) => $p->total() === 21 && $p->count() === ($pagina === 1 ? 20 : 1));
        }
    }

    public function test_exportaciones_completas_y_proteccion_de_textos(): void
    {
        $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $this->pagos(21);
        Paciente::query()->update(['nombres' => '=2+3; "Ángel"']);
        foreach (ConsultarInformes::TITULOS as $tipo => $titulo) {
            $url = route('informes.'.$tipo.'.exportar', ['formato' => 'csv'] + $this->periodo());
            $respuesta = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertDownload();
            $csv = $respuesta->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
            $lineas = explode("\r\n", $csv);
            $this->assertSame(ConsultarInformes::COLUMNAS[$tipo], str_getcsv(substr($lineas[0], 3), ';', '"', ''));
            $cantidad = in_array($tipo, ['atenciones', 'ingresos']) ? ($tipo === 'atenciones' ? 22 : 21) : 0;
            $this->assertStringContainsString('"Total de registros";'.$cantidad, $csv);
            if ($tipo === 'ingresos') {
                $this->assertStringContainsString('230000.60', $csv);
                $this->assertSame(21, substr_count($csv, "'=2+3;"));
                $this->assertStringContainsString('""Ángel""', $csv);
            }
            $pdf = $this->get(route('informes.'.$tipo.'.exportar', ['formato' => 'pdf'] + $this->periodo()))->assertOk()->assertDownload()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->get($url.'&total=100')->assertUnprocessable();
            $this->get(route('informes.'.$tipo.'.exportar', 'csv'))->assertUnprocessable();
        }
        $this->get('/informes/ingresos/exportar/xml')->assertNotFound();
    }

    public function test_permisos_independientes_y_validacion(): void
    {
        $this->seed(SecuritySeeder::class);
        $antes = DB::table('permiso_rol')->count();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $this->seed(SprintCincoPermissionsSeeder::class);
        $this->assertDatabaseCount('permiso_rol', $antes + 25);
        $url = route('auditoria.index');
        $rutas = [$url, route('tramites-eps.consulta'), route('tramites-eps.listado')];
        foreach (ConsultarInformes::TITULOS as $tipo => $titulo) {
            $rutas[] = route('informes.'.$tipo);
            $rutas[] = route('informes.'.$tipo.'.exportar', ['formato' => 'csv'] + $this->periodo());
        }
        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
        foreach (['Administrador', 'Médico', 'Administrativo'] as $nombre) {
            $actor = User::factory()->for(Rol::where('nombre', $nombre)->sole())->create();
            $this->actingAs($actor);
            $this->get($url)->assertStatus($nombre === 'Administrador' ? 200 : 403);
            foreach (array_slice($rutas, 1) as $ruta) {
                $this->get($ruta)->assertOk();
            }
        }
        foreach (['?fecha_final=2026-01-01', '?fecha_inicial=2026-02-30&fecha_final=2026-04-01', '?fecha_inicial=2026-05-10&fecha_final=2026-01-01', '?eps_id=99999', '?estado=NULO', '?total=42', '?eps_id[]=2'] as $query) {
            $this->get(route('tramites-eps.listado').$query)->assertUnprocessable();
        }
        foreach (ConsultarInformes::TITULOS as $tipo => $titulo) {
            $this->get(route('informes.'.$tipo).'?fecha_inicial=2026-03-02')->assertUnprocessable();
        }
        $limitado = User::factory()->create();
        $this->actingAs($limitado);
        $menu = $this->get(route('dashboard'))->assertOk();
        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            $menu->assertDontSee($ruta);
        }
        foreach (['RF-062', 'RF-050', 'RF-047', 'RF-048'] as $permiso) {
            $limitado->rol->permisos()->sync([Permiso::where('codigo', $permiso)->sole()->id]);
            foreach (['csv', 'pdf'] as $formato) {
                $this->get(route('informes.ingresos.exportar', ['formato' => $formato] + $this->periodo()))->assertForbidden();
            }
            $this->get(route('informes.ingresos', $this->periodo()))->assertStatus($permiso === 'RF-050' ? 200 : 403)->assertDontSee('Exportar informe');
            $this->get(route('tramites-eps.consulta'))->assertStatus($permiso === 'RF-047' ? 200 : 403);
            $this->get(route('tramites-eps.listado'))->assertStatus($permiso === 'RF-048' ? 200 : 403)->assertDontSee('Ver ficha');
            $this->get(route('tramites-eps.soportes.download', [1, 1]))->assertForbidden();
            $this->get(route('tramites-eps.estados.index'))->assertForbidden();
        }
        $actor->forceFill(['estado' => 'inactivo'])->save();
        foreach ($rutas as $ruta) {
            $this->actingAs($actor)->get($ruta)->assertRedirect();
        }
    }

    public function test_auditoria_sistema_autor_filtros_inmutabilidad_y_rollback(): void
    {
        $actor = User::factory()->administrator()->create();
        $this->seed([PacientePermissionsSeeder::class, SprintCincoPermissionsSeeder::class]);
        Departamento::create(['codigo' => '76', 'nombre' => 'Valle']);
        Municipio::create(['codigo' => '76001', 'departamento_codigo' => '76', 'nombre' => 'Cali', 'tipo_territorial' => 'Municipio']);
        $evento = Auditoria::registrar('ROL_INICIAL_ASIGNADO', $actor, 'Texto privado de prueba');
        $this->assertNull($evento->user_id);
        $this->actingAs($actor);
        $datos = ['tipo_documento' => 'CC', 'numero_documento' => '00001', 'nombres' => 'Paciente', 'apellidos' => 'Ficticio', 'sexo' => 'OTRO', 'fecha_nacimiento' => '2000-01-01', 'telefono' => '3000000000', 'direccion' => 'Sede ficticia', 'departamento_codigo' => '76', 'municipio_codigo' => '76001', 'tipo_paciente' => 'EPS', 'autor' => 999, 'fecha_hora' => '2000-01-01'];
        $this->freezeSecond();
        $this->post(route('pacientes.store'), $datos + ['user_id' => 999])->assertInvalid('user_id');
        $this->post(route('pacientes.store'), $datos)->assertSessionHasNoErrors();
        $paciente = Paciente::sole();
        $eventoPaciente = Auditoria::where('accion', 'PACIENTE_CREADO')->sole();
        $this->assertSame([$actor->id, $paciente->id, 'Paciente', 'EXITO', now()->timestamp], [$eventoPaciente->user_id, $eventoPaciente->registro_id, $eventoPaciente->entidad, $eventoPaciente->resultado, $eventoPaciente->fecha_hora->timestamp]);
        $url = route('auditoria.index');
        $this->get($url.'?usuario=SISTEMA')->assertOk()->assertDontSee('Texto privado de prueba')->assertViewHas('filas', fn ($p) => $p->total() === 1 && $p->first()[2] === 'SISTEMA');
        $this->get(route('auditoria.index', ['accion' => 'PACIENTE_CREADO', 'entidad' => 'Paciente', 'usuario' => $actor->id] + $this->periodo()))->assertViewHas('filas', fn ($p) => $p->total() === 1 && $p->first()[0] === $eventoPaciente->id);
        $this->get($url.'?usuario=99999')->assertUnprocessable();
        $this->delete($url)->assertStatus(405);
        $this->put($url)->assertStatus(405);
        $this->assertDatabaseCount('auditorias', 2);
        $this->post(route('pacientes.store'), ['tipo_documento' => 'TI'] + $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pacientes', 2);
        Auditoria::creating(fn () => false);
        $datos['tipo_documento'] = 'CE';
        $this->post(route('pacientes.store'), $datos)->assertServerError();
        $this->assertDatabaseCount('pacientes', 2);
        $this->assertDatabaseCount('historias_clinicas', 2);
        $this->assertDatabaseCount('auditorias', 3);
    }

    public function test_servicio_y_csv_superan_un_lote_sin_duplicar_remisiones(): void
    {
        $this->actorTramites();
        $this->seed(SprintCincoPermissionsSeeder::class);
        $eps = Eps::factory()->create();
        $paciente = Paciente::factory()->create();
        $hoy = RemisionEps::hoy();
        $numeros = [];
        $datos = [];
        for ($i = 1; $i <= 501; $i++) {
            $numero = sprintf('%06d', $i);
            $numeros[] = $numero;
            $datos[] = [
                'eps_id' => $eps->id, 'paciente_id' => $paciente->id, 'numero_remision' => $numero,
                'fecha_remision' => $hoy, 'vigencia_hasta' => $hoy, 'estado' => 'VIGENTE', 'servicio_autorizado' => 'Prueba',
            ];
        }
        foreach (array_chunk($datos, 100) as $grupo) {
            RemisionEps::insert($grupo);
        }

        $servicio = app(ConsultarInformes::class);
        $filtros = $this->periodo() + ['eps_id' => $eps->id];
        $consulta = $servicio->consulta('remisiones', $filtros);
        $this->assertNull($servicio->total('remisiones', $consulta));
        $this->assertSame('000501', $servicio->fila('remisiones', $consulta->first())[0]);

        $csv = $this->get(route('informes.remisiones.exportar', ['formato' => 'csv'] + $filtros))->assertOk()->streamedContent();
        $lineas = array_slice(explode("\r\n", $csv), 1, 501);
        $this->assertSame(array_reverse($numeros), array_map(fn (string $linea): string => str_getcsv($linea, ';', '"', '')[0], $lineas));
        $this->assertStringContainsString('"Total de registros";501', $csv);
        $this->assertStringContainsString($eps->nit, $csv);
    }
}
