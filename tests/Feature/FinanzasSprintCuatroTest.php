<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Liquidacion;
use App\Models\PagoParticular;
use App\Models\RecaudoCuotaModeradora;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\EscenariosFinancierosSprintCuatro;
use Tests\TestCase;

class FinanzasSprintCuatroTest extends TestCase
{
    use EscenariosFinancierosSprintCuatro;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (! app()->environment('testing') || app()->configurationIsCached() || $db->getDriverName() !== 'sqlite'
            || $db->getDatabaseName() !== ':memory:' || $db->getConfig('url')) {
            throw new LogicException('Se requiere SQLite en memoria.');
        }
    }

    public function test_ca037_anula_una_vez_preserva_pago_y_requiere_intencion_nueva_para_reemplazar(): void
    {
        $actor = $this->actorFinanciero();
        $liquidacion = $this->liquidacionParticular($actor);
        $registrar = route('pagos-particulares.pagos.store', $liquidacion);
        $original = $this->intencionMovimiento($liquidacion, false);
        $obsoleta = $this->intencionMovimiento($liquidacion, false);
        $this->postJson($registrar, $original)->assertRedirect();
        $pago = $liquidacion->pagoVigente()->sole();
        $campos = ['estado', 'liquidacion_vigente_id', 'fecha_anulacion', 'anulado_por', 'motivo_anulacion'];
        $base = Arr::except($pago->getAttributes(), $campos);
        $datos = ['numero_recibo' => $pago->numero_recibo, 'confirmacion' => '1', 'motivo_anulacion' => 'Corrección ficticia.'];
        $this->get(route('pagos-particulares.anulaciones.buscar', ['numero_recibo' => $pago->numero_recibo]))
            ->assertOk()->assertSee($pago->numero_recibo)->assertSee('80000.00 COP')->assertSee('REGISTRADO');
        $anular = route('pagos-particulares.anulaciones.store');
        $this->postJson($anular, Arr::except($datos, ['motivo_anulacion']))->assertUnprocessable();
        $this->postJson($anular, Arr::except($datos, ['confirmacion']))->assertUnprocessable();
        $this->postJson($anular, $datos + ['valor_pagado' => 0])->assertUnprocessable();
        $this->assertSame('REGISTRADO', $pago->fresh()->estado);
        $this->postJson($anular, $datos)->assertRedirect();
        $pago->refresh();
        $this->assertSame($base, Arr::except($pago->getAttributes(), $campos));
        $this->assertSame([$actor->id, 'ANULADO', $datos['motivo_anulacion']], [$pago->anulado_por, $pago->estado, $pago->motivo_anulacion]);
        $this->assertNotNull($pago->fecha_anulacion);
        $this->assertNotSame($datos['motivo_anulacion'], $pago->getRawOriginal('motivo_anulacion'));
        $this->assertSame('PENDIENTE_PAGO', $liquidacion->estadoParticular());
        $this->postJson($anular, $datos)->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->assertSame(1, Auditoria::query()->where('accion', 'PAGO_PARTICULAR_ANULADO')->count());
        $this->postJson($registrar, $original)->assertRedirect(route('pagos-particulares.pagos.resultado', [$liquidacion, $pago]));
        $this->postJson($registrar, $obsoleta)->assertUnprocessable()->assertJsonValidationErrors('intencion');
        $this->postJson($registrar, $this->intencionMovimiento($liquidacion, false))->assertRedirect();
        $this->assertSame('PAGADA', $liquidacion->estadoParticular());
        $this->postJson($registrar, $obsoleta)->assertUnprocessable()->assertJsonValidationErrors('intencion');
        $this->assertNotSame($pago->numero_recibo, $liquidacion->pagoVigente()->sole()->numero_recibo);
        $this->assertDatabaseCount('pagos_particulares', 2);
    }

    public function test_ca038_valida_parametro_y_firma_y_preserva_valor_congelado(): void
    {
        $this->actorFinanciero();
        $atencion = $this->atencionFinanciera();
        $ver = route('cuotas.liquidaciones.show', $atencion);
        $guardar = route('cuotas.liquidaciones.store', $atencion);
        $this->get(route('cuotas.liquidaciones.index'))->assertOk()->assertSee($atencion->cita->paciente->nombres);
        config(['medisoft.valor_cuota_demo' => null]);
        $this->get($ver)->assertOk()->assertSee('Falta configurar')->assertDontSee('name="version_importe"', false);
        foreach (['', '-5', '0.001', '1e4', true, '10000000000.00', '1,00'] as $invalido) {
            config(['medisoft.valor_cuota_demo' => $invalido]);
            $this->get($ver)->assertOk()->assertSee('es inválido')->assertDontSee('name="version_importe"', false);
        }
        $intencion = $this->confirmacionCuota($atencion);
        config(['medisoft.valor_cuota_demo' => '15000.01']);
        $this->postJson($guardar, $intencion)->assertUnprocessable()->assertJsonValidationErrors('version_importe');
        $this->assertDatabaseCount('liquidaciones', 0);
        $this->postJson($guardar, $this->confirmacionCuota($atencion) + ['paciente_id' => 9])->assertUnprocessable();
        $cuota = $this->cuota($atencion);
        $this->assertSame(['EPS', '10000.00', 'PENDIENTE_PAGO'], [$cuota->modalidad, $cuota->valor_total, $cuota->estadoCuota()]);
        config(['medisoft.valor_cuota_demo' => null]);
        $this->postJson($guardar, $intencion)->assertRedirect();
        $this->get($ver)->assertOk()->assertSee('10000.00 COP')->assertSee('PENDIENTE_PAGO')->assertSee($atencion->cita->remision->eps->nombre);
        $this->assertDatabaseCount('liquidaciones', 1);
        $this->assertSame(1, Auditoria::query()->where('accion', 'CUOTA_MODERADORA_LIQUIDADA')->count());
        $this->get(route('cuotas.liquidaciones.show', $this->atencionFinanciera(false)))->assertUnprocessable();
    }

    public function test_ca03802_ca03902_exenta_sin_transaccion_y_rechazo_por_servidor(): void
    {
        $this->actorFinanciero();
        $cuota = $this->cuota($this->atencionFinanciera(), '0.00');
        $this->assertSame('EXENTA', $cuota->estadoCuota());
        $this->get(route('cuotas.recaudos.show', $cuota))->assertOk()->assertSee('Cuota EXENTA')->assertDontSee('name="intencion"', false);
        $this->postJson(route('cuotas.recaudos.store', $cuota), [
            'confirmacion' => '1', 'clave_envio' => (string) Str::uuid(), 'intencion' => 'ficticia',
            'fecha_recaudo' => now('America/Bogota')->toDateString(), 'valor_recaudado' => '0.00', 'metodo_pago' => 'EFECTIVO',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 0);
    }

    public function test_ca039_recaudo_completo_repeticion_obsoleta_y_reemplazo_despues_de_rf042(): void
    {
        $this->actorFinanciero();
        $cuota = $this->cuota($this->atencionFinanciera());
        $url = route('cuotas.recaudos.store', $cuota);
        $datos = $this->intencionMovimiento($cuota);
        $obsoleta = $this->intencionMovimiento($cuota);
        $this->get(route('cuotas.recaudos.index'))->assertOk()->assertSee($cuota->atencion->cita->paciente->nombres);
        foreach ([['valor_recaudado' => '1.10'], ['valor_recaudado' => '10000.01'], ['valor_recaudado' => '-1'],
            ['valor_recaudado' => '10000.001'], ['fecha_recaudo' => '2000-01-01'], ['fecha_recaudo' => '2100-01-01'],
            ['metodo_pago' => 'OTRO'], ['intencion' => 'obsoleta'], ['liquidacion_id' => 1], ['confirmacion' => null]] as $error) {
            $this->postJson($url, array_replace($datos, $error))->assertUnprocessable();
        }
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 0);
        $this->postJson($url, $datos)->assertRedirect();
        $vigente = $cuota->recaudoVigente()->sole();
        $this->assertSame('10000.00', $vigente->valor_recaudado);
        $this->assertSame('PAGADA', $cuota->estadoCuota());
        $this->assertNotSame($datos['observacion'], $vigente->getRawOriginal('observacion'));
        $resultado = route('cuotas.recaudos.resultado', [$cuota, $vigente]);
        $this->postJson($url, $datos)->assertRedirect($resultado);
        $this->postJson($url, $obsoleta)->assertRedirect($resultado);
        $this->postJson($url, array_replace($datos, ['metodo_pago' => 'TARJETA']))->assertUnprocessable();
        $this->get($resultado)->assertOk()->assertSee($vigente->numero_comprobante)->assertSee('PAGADA');
        $this->postJson(route('recaudos.anulaciones.anular'), ['numero_comprobante' => $vigente->numero_comprobante,
            'motivo_anulacion' => 'Corrección ficticia.', 'confirmacion' => '1'])->assertRedirect();
        $this->assertSame('PENDIENTE_PAGO', $cuota->estadoCuota());
        $this->postJson($url, $datos)->assertRedirect($resultado);
        $this->postJson($url, $obsoleta)->assertUnprocessable()->assertJsonValidationErrors('intencion');
        $this->postJson($url, $this->intencionMovimiento($cuota))->assertRedirect();
        $this->assertSame('ANULADO', $vigente->fresh()->estado);
        $this->postJson($url, $obsoleta)->assertUnprocessable()->assertJsonValidationErrors('intencion');
        $this->postJson($url, $datos)->assertRedirect($resultado);
        $this->assertNotSame($vigente->numero_comprobante, $cuota->recaudoVigente()->sole()->numero_comprobante);
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 2);
        $this->assertSame(2, Auditoria::query()->where('accion', 'RECAUDO_REGISTRADO')->count());
    }

    public function test_ca03704_ca03804_ca03904_deniega_usuario_sin_permiso_antes_de_consultar_recursos(): void
    {
        $rol = Rol::query()->create(['nombre' => 'Sin permisos S4']);
        $this->actingAs(User::factory()->for($rol)->create());
        foreach (['pagos-particulares.anulaciones.store' => [], 'cuotas.liquidaciones.store' => [999999], 'cuotas.recaudos.store' => [999999]] as $ruta => $parametros) {
            $this->postJson(route($ruta, $parametros), [])->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 0);
        $this->assertDatabaseCount('liquidaciones', 0);
        $this->assertDatabaseCount('auditorias', 0);
    }

    public function test_limites_decimales_exactos_y_relaciones_incompatibles(): void
    {
        $actor = $this->actorFinanciero();
        $particular = $this->liquidacionParticular($actor);
        $this->get(route('cuotas.recaudos.show', $particular))->assertUnprocessable();
        $atencion = $this->atencionFinanciera();
        $cuota = $this->cuota($atencion, '9999999999.99');
        $this->postJson(route('cuotas.recaudos.store', $cuota), $this->intencionMovimiento($cuota))->assertRedirect();
        $this->assertSame('9999999999.99', $cuota->recaudoVigente()->sole()->valor_recaudado);
        $otra = $this->atencionFinanciera();
        $confirmacion = $this->confirmacionCuota($otra);
        $otra->cita->remision()->update(['paciente_id' => $atencion->cita->paciente_id]);
        $this->get(route('cuotas.liquidaciones.show', $otra))->assertUnprocessable();
        $this->postJson(route('cuotas.liquidaciones.store', $otra), $confirmacion)->assertUnprocessable();
        $this->assertFalse(Liquidacion::query()->where('atencion_medica_id', $otra->id)->exists());
        $incompatible = $this->atencionFinanciera();
        Liquidacion::query()->create(['atencion_medica_id' => $incompatible->id, 'modalidad' => 'PARTICULAR',
            'valor_total' => '80000.00', 'fecha_liquidacion' => now(), 'creado_por' => $actor->id]);
        $this->get(route('cuotas.liquidaciones.show', $incompatible))->assertConflict();
        $this->postJson(route('cuotas.liquidaciones.store', $incompatible), $confirmacion)->assertConflict();
    }

    public function test_fallo_de_auditoria_revierte_anulacion_liquidacion_y_recaudo(): void
    {
        $actor = $this->actorFinanciero();
        $liquidacion = $this->liquidacionParticular($actor);
        $pago = PagoParticular::factory()->for($liquidacion)->create();
        $sinLiquidar = $this->atencionFinanciera();
        $confirmacion = $this->confirmacionCuota($sinLiquidar);
        $cuota = $this->cuota($this->atencionFinanciera());
        $intencion = $this->intencionMovimiento($cuota);
        Auditoria::creating(fn () => DB::select('SELECT id FROM auditoria_no_disponible_qa'));
        try {
            $this->postJson(route('pagos-particulares.anulaciones.store'), ['numero_recibo' => $pago->numero_recibo,
                'confirmacion' => '1', 'motivo_anulacion' => 'Prueba ficticia.'])->assertServiceUnavailable();
            $this->postJson(route('cuotas.liquidaciones.store', $sinLiquidar), $confirmacion)->assertServiceUnavailable();
            $this->postJson(route('cuotas.recaudos.store', $cuota), $intencion)->assertServiceUnavailable();
        } finally {
            Auditoria::flushEventListeners();
        }
        $this->assertSame('REGISTRADO', $pago->fresh()->estado);
        $this->assertFalse(Liquidacion::query()->where('atencion_medica_id', $sinLiquidar->id)->exists());
        $this->assertFalse(RecaudoCuotaModeradora::query()->exists());
    }
}
