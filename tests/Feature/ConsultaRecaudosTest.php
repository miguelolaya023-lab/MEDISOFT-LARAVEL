<?php

namespace Tests\Feature;

use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\Eps;
use App\Models\Liquidacion;
use App\Models\Paciente;
use App\Models\PagoParticular;
use App\Services\HistorialPagosResultado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparaRecaudos;
use Tests\TestCase;

class ConsultaRecaudosTest extends TestCase
{
    use PreparaRecaudos, RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (! app()->environment('testing') || app()->configurationIsCached() || $db->getDriverName() !== 'sqlite'
            || $db->getDatabaseName() !== ':memory:' || $db->getConfig('url')) {
            throw new LogicException('Estas pruebas requieren SQLite en memoria.');
        }
    }

    public function test_comprobante_anulado_por_rf042_conserva_numero_datos_y_marca_impresa_en_cada_reimpresion(): void
    {
        $actor = $this->actorCon('RF-042');
        $paciente = Paciente::factory()->create();
        $eps = Eps::factory()->create();
        $cuota = $this->cuota($actor, $paciente, $eps);
        $recaudo = $this->recaudo($cuota, ['metodo_pago' => 'TARJETA', 'observacion' => 'Nota confidencial']);
        $numero = ['numero_comprobante' => $recaudo->numero_comprobante];
        $url = route('recaudos.comprobantes.buscar', $numero);
        $lector = $this->actorCon('RF-040');
        $this->actingAs($lector)->get($url)->assertOk()->assertSee($recaudo->numero_comprobante)->assertSee($paciente->nombres)
            ->assertSee($eps->nombre)->assertSee($recaudo->fecha_recaudo->format('d/m/Y'))->assertSee('10000.00 COP')->assertSee('TARJETA')
            ->assertSee('REGISTRADO')->assertSee('window.print()')->assertDontSee('Nota confidencial');
        $this->get(route('cuotas.recaudos.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('recaudos.anulaciones.buscar', $numero))->assertOk()->assertSee('Confirmar anulación');
        $this->get($url)->assertForbidden();
        $campos = ['estado', 'motivo_anulacion', 'fecha_anulacion', 'anulado_por', 'liquidacion_vigente_id'];
        $antes = Arr::except($recaudo->getAttributes(), $campos);
        $this->post(route('recaudos.anulaciones.anular'), $this->anularDatos($recaudo))->assertRedirect(route('recaudos.anulaciones.buscar', $numero));
        $recaudo->refresh();
        $this->assertSame($antes, Arr::except($recaudo->getAttributes(), $campos));
        $this->assertSame('PENDIENTE_PAGO', $cuota->estadoCuota());
        $this->assertSame($actor->id, $recaudo->anulado_por);
        $this->assertNotNull($recaudo->fecha_anulacion);
        $this->assertSame('Corrección ficticia de caja', $recaudo->motivo_anulacion);
        $this->assertNotSame($recaudo->motivo_anulacion, $recaudo->getRawOriginal('motivo_anulacion'));
        $this->postJson(route('recaudos.anulaciones.anular'), $this->anularDatos($recaudo))->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->actingAs($lector);
        for ($i = 0; $i < 2; $i++) {
            $this->get($url)->assertOk()->assertSee('ANULADO')->assertSee('Recaudo histórico sin vigencia')->assertSee('med-comprobante')
                ->assertSee($recaudo->numero_comprobante)->assertSee('10000.00 COP')->assertDontSee('Corrección ficticia de caja')
                ->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->get(route('recaudos.comprobantes.buscar', ['numero_comprobante' => 'CM-'.Str::ulid()]))->assertNotFound()->assertDontSee('window.print()');
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 1);
        $this->assertDatabaseCount('auditorias', 1);
    }

    public function test_consulta_eps_activa_e_inactiva_con_filtros_combinables_y_total_completo_exacto(): void
    {
        $actor = $this->actorCon('RF-041');
        $eps = Eps::factory()->create();
        $otra = Eps::factory()->create();
        $paciente = Paciente::factory()->create();
        $fecha = now('America/Bogota')->toDateString();
        for ($i = 0; $i < 21; $i++) {
            $this->recaudo($this->cuota($actor, $paciente, $eps, $i === 0 ? '9999999999.99' : '0.01'));
        }
        $anulado = $this->recaudo($this->cuota($actor, $paciente, $eps, '0.10'), ['estado' => 'ANULADO']);
        $ajeno = $this->recaudo($this->cuota($actor, $paciente, $otra, '0.20'));
        $eps->forceFill(['estado' => 'INACTIVA'])->save();
        $this->actingAs($actor);
        $url = fn (array $filtros): string => route('recaudos.consultas.index', $filtros);
        $this->get($url([]))->assertOk()->assertViewHas('total', '10000000000.39')->assertSee($ajeno->numero_comprobante);
        $this->get($url(['eps_id' => $eps->id]))->assertOk()->assertSee($anulado->numero_comprobante)->assertSee('(inactiva)')
            ->assertDontSee($ajeno->numero_comprobante)->assertDontSee('Ver comprobante')->assertViewHas('total', '10000000000.19');
        $this->get($url(['estado' => 'ANULADO']))->assertOk()->assertSee($anulado->numero_comprobante)->assertViewHas('total', '0.00');
        $filtros = ['eps_id' => $eps->id, 'fecha_inicial' => $fecha, 'fecha_final' => $fecha, 'estado' => 'REGISTRADO'];
        $this->get($url($filtros))->assertOk()->assertViewHas('total', '10000000000.19')->assertDontSee($anulado->numero_comprobante)
            ->assertViewHas('recaudos', fn ($p) => $p->count() === 20 && $p->total() === 21)->assertSee('eps_id='.$eps->id);
        $this->get($url($filtros + ['page' => 2]))->assertOk()->assertViewHas('total', '10000000000.19')->assertViewHas('recaudos', fn ($p) => $p->count() === 1);
        $this->get($url(['eps_id' => Eps::factory()->create()->id]))->assertOk()->assertViewHas('total', '0.00')->assertSee('No se encontraron recaudos');
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_historial_reune_ambos_tipos_con_identidad_compuesta_totales_y_enlaces_independientes(): void
    {
        $actor = $this->actorCon('RF-014');
        $paciente = Paciente::factory()->create(['tipo_documento' => 'CC', 'numero_documento' => '012345']);
        $otro = Paciente::factory()->create(['tipo_documento' => 'TI', 'numero_documento' => '012345']);
        $eps = Eps::factory()->create();
        $cuota = $this->cuota($actor, $paciente, $eps, '0.20');
        $recaudo = $this->recaudo($cuota);
        $ajeno = $this->recaudo($this->cuota($actor, $otro, $eps));
        $this->cuota($actor, $paciente, $eps, '0.00');
        $this->cuota($actor, $paciente, $eps);
        $cita = Cita::factory()->for($paciente)->create(['estado' => 'ATENDIDA']);
        $atencion = AtencionMedica::factory()->for($cita)->create(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()->subDay()]);
        $particular = Liquidacion::query()->create([
            'atencion_medica_id' => $atencion->id, 'modalidad' => 'PARTICULAR', 'valor_total' => '0.10', 'creado_por' => $actor->id, 'fecha_liquidacion' => now(),
        ]);
        $pago = PagoParticular::factory()->for($particular, 'liquidacion')->create(['valor_pagado' => '0.10', 'fecha_pago' => $recaudo->fecha_recaudo]);
        $this->assertSame($pago->id, $recaudo->id);
        $rango = ['pacienteId' => $paciente, 'fecha_inicial' => $recaudo->fecha_recaudo->toDateString(), 'fecha_final' => $recaudo->fecha_recaudo->toDateString()];
        $url = route('pacientes.historial-pagos.resultados', $rango);
        $enlacePago = route('pagos-particulares.comprobantes.buscar', ['numero_recibo' => $pago->numero_recibo]);
        $enlaceCuota = route('recaudos.comprobantes.buscar', ['numero_comprobante' => $recaudo->numero_comprobante]);
        $this->actingAs($actor)->get($url)->assertOk()->assertSee($pago->numero_recibo)->assertSee($recaudo->numero_comprobante)->assertDontSee($ajeno->numero_comprobante)
            ->assertViewHas('historial', fn (HistorialPagosResultado $h) => $h->totalParticular === '0.10' && $h->totalCuotaModeradora === '0.20' &&
                $h->movimientos->pluck('tipo')->all() === ['CUOTA_MODERADORA', 'PARTICULAR'])
            ->assertDontSee($enlacePago)->assertDontSee($enlaceCuota);
        $this->actingAs($this->actorCon('RF-014', 'RF-035'))->get($url)->assertSee($enlacePago)->assertDontSee($enlaceCuota);
        $this->actingAs($this->actorCon('RF-014', 'RF-040'))->get($url)->assertDontSee($enlacePago)->assertSee($enlaceCuota);
        $this->get(route('pacientes.historial-pagos.resultados', $rango + ['tipo_cobro' => 'CUOTA_MODERADORA']))->assertOk()
            ->assertSee($recaudo->numero_comprobante)->assertDontSee($pago->numero_recibo)
            ->assertViewHas('historial', fn ($h) => $h->totalParticular === '0.00' && $h->totalCuotaModeradora === '0.20');
        $cajero = $this->actorCon('RF-034', 'RF-037');
        $this->actingAs($cajero)->post(route('pagos-particulares.anulaciones.store'), [
            'numero_recibo' => $pago->numero_recibo, 'confirmacion' => '1', 'motivo_anulacion' => 'Corrección de prueba',
        ])->assertRedirect();
        $form = $this->get(route('pagos-particulares.pagos.show', $particular))->assertOk();
        $this->post(route('pagos-particulares.pagos.store', $particular), [
            'clave_envio' => $form->viewData('clave'), 'intencion' => $form->viewData('intencion'), 'confirmacion' => '1',
            'valor_pagado' => '0.10', 'fecha_pago' => $rango['fecha_final'], 'metodo_pago' => 'EFECTIVO',
        ])->assertRedirect();
        $sustituto = $particular->pagoVigente()->sole();
        $this->assertNotSame($pago->numero_recibo, $sustituto->numero_recibo);
        $this->actingAs($actor)->get($url)->assertOk()->assertSee($sustituto->numero_recibo)->assertSee($pago->numero_recibo)->assertSee('ANULADO')
            ->assertViewHas('historial', fn ($h) => $h->totalParticular === '0.10' && $h->totalCuotaModeradora === '0.20' && $h->movimientos->total() === 3);
    }

    public function test_anulacion_y_reemplazo_conservan_radicacion_soporte_y_total_de_cuota(): void
    {
        $actor = $this->actorCon('RF-039', 'RF-042', 'RF-014');
        $paciente = Paciente::factory()->create();
        $eps = Eps::factory()->create();
        $cuota = $this->cuota($actor, $paciente, $eps);
        $this->actingAs($actor);
        $primera = $this->intencionRecaudo($cuota);
        $obsoleta = $this->intencionRecaudo($cuota);
        $url = route('cuotas.recaudos.store', $cuota);
        $this->postJson($url, $primera)->assertRedirect();
        $original = $cuota->recaudoVigente()->sole();
        $tramite = DB::table('tramites_cobro_eps')->insertGetId([
            'numero_tramite' => 'TE-'.Str::ulid(), 'atencion_medica_id' => $cuota->atencion_medica_id, 'eps_id' => $eps->id,
            'estado' => 'RADICADO', 'fecha_creacion' => now(), 'creado_por' => $actor->id,
            'numero_radicado' => 'QA-00007', 'fecha_radicacion' => $primera['fecha_recaudo'],
        ]);
        DB::table('soportes_tramite_eps')->insert([
            'tramite_id' => $tramite, 'tipo_soporte' => 'OTRO', 'nombre_archivo' => encrypt('qa.png'),
            'ruta_privada' => (string) Str::uuid(), 'mime_type' => 'image/png', 'tamano_bytes' => 42,
            'sha256' => str_repeat('0', 64), 'fecha_carga' => now(), 'creado_por' => $actor->id,
        ]);
        $antes = (array) DB::table('tramites_cobro_eps')->find($tramite);
        $soporte = (array) DB::table('soportes_tramite_eps')->where('tramite_id', $tramite)->sole();
        $this->postJson(route('recaudos.anulaciones.anular'), $this->anularDatos($original))->assertRedirect();
        $this->postJson($url, $obsoleta)->assertUnprocessable();
        $this->postJson($url, $primera)->assertRedirect(route('cuotas.recaudos.resultado', [$cuota, $original]));
        $this->assertSame('PENDIENTE_PAGO', $cuota->estadoCuota());
        $this->postJson($url, $this->intencionRecaudo($cuota))->assertRedirect();
        $sustituto = $cuota->recaudoVigente()->sole();
        $this->assertNotSame($original->numero_comprobante, $sustituto->numero_comprobante);
        $this->assertSame('PAGADA', $cuota->estadoCuota());
        $this->assertSame($antes, (array) DB::table('tramites_cobro_eps')->find($tramite));
        $this->assertSame($soporte, (array) DB::table('soportes_tramite_eps')->where('tramite_id', $tramite)->sole());
        $this->assertSame('10000.00', $cuota->fresh()->valor_total);
        $rango = ['pacienteId' => $paciente, 'fecha_inicial' => $primera['fecha_recaudo'], 'fecha_final' => $primera['fecha_recaudo']];
        $this->get(route('pacientes.historial-pagos.resultados', $rango))->assertOk()->assertSee($original->numero_comprobante)->assertSee($sustituto->numero_comprobante)
            ->assertViewHas('historial', fn ($h) => $h->movimientos->total() === 2 && $h->totalCuotaModeradora === '10000.00');
    }

    public static function operacionesProtegidas(): array
    {
        return [
            ['RF-040', 'recaudos.comprobantes.buscar', 'getJson'], ['RF-041', 'recaudos.consultas.index', 'getJson'],
            ['RF-042', 'recaudos.anulaciones.anular', 'postJson'],
        ];
    }

    #[DataProvider('operacionesProtegidas')]
    public function test_acceso_independiente_y_validacion_sin_cambios(string $codigo, string $ruta, string $metodo): void
    {
        $url = route($ruta);
        $this->$metodo($url)->assertUnauthorized();
        $this->actingAs($this->actorCon('RF-039'))->$metodo($url)->assertForbidden();
        $actor = $this->actorCon($codigo);
        $this->actingAs($actor);
        if ($codigo === 'RF-041') {
            foreach ([['eps_id' => 99999], ['eps_id' => [], 'estado' => 'X'], ['fecha_inicial' => '2026-01-01'],
                ['fecha_inicial' => '2026-01-03', 'fecha_final' => '2026-01-01'], ['page' => 0], ['numero_documento' => 'privado']] as $filtros) {
                $this->get(route($ruta, $filtros))->assertUnprocessable()->assertDontSee('privado');
            }
        } else {
            $this->$metodo($url)->assertUnprocessable()->assertJsonValidationErrors('numero_comprobante');
        }
        if ($codigo === 'RF-042') {
            $datos = ['numero_comprobante' => 'CM-'.Str::ulid(), 'motivo_anulacion' => '   ', 'confirmacion' => '0', 'creado_por' => $actor->id];
            $this->postJson($url, $datos)->assertUnprocessable()->assertJsonValidationErrors(['motivo_anulacion', 'confirmacion', 'solicitud']);
            $this->post($url, ['motivo_anulacion' => 'Razón confidencial'])->assertUnprocessable()->assertDontSee('Razón confidencial')->assertSessionMissing('_old_input');
        }
        $actor->forceFill(['estado' => 'inactivo'])->save();
        $this->$metodo($url)->assertRedirect(route('login'));
        $this->assertDatabaseCount('auditorias', 0);
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 0);
    }

    public function test_fallo_de_auditoria_revierte_anulacion_y_campos_cifrados(): void
    {
        $actor = $this->actorCon('RF-042');
        $recaudo = $this->recaudo($this->cuota($actor, Paciente::factory()->create(), Eps::factory()->create()));
        $antes = $recaudo->getAttributes();
        DB::statement("CREATE TRIGGER fallo_rf042 BEFORE INSERT ON auditorias BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
        $this->actingAs($actor)->postJson(route('recaudos.anulaciones.anular'), $this->anularDatos($recaudo))->assertStatus(503)
            ->assertDontSee('Corrección ficticia de caja')->assertDontSee('INSERT INTO')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($antes, $recaudo->fresh()->getAttributes());
        $this->assertDatabaseCount('auditorias', 0);
    }
}
