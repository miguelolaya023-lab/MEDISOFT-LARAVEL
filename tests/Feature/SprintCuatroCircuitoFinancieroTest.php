<?php

namespace Tests\Feature;

use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\Departamento;
use App\Models\DisponibilidadMedica;
use App\Models\Eps;
use App\Models\Liquidacion;
use App\Models\Medico;
use App\Models\Municipio;
use App\Models\Paciente;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\TramiteCobroEps;
use App\Models\User;
use Database\Seeders\AtencionMedicaPermissionsSeeder;
use Database\Seeders\CicloClinicoPermissionsSeeder;
use Database\Seeders\CitaEpsPermissionsSeeder;
use Database\Seeders\CitaPermissionsSeeder;
use Database\Seeders\ComprobanteParticularPermissionsSeeder;
use Database\Seeders\EpsPermissionsSeeder;
use Database\Seeders\HistorialPagosPermissionsSeeder;
use Database\Seeders\LiquidacionParticularPermissionsSeeder;
use Database\Seeders\PagoParticularPermissionsSeeder;
use Database\Seeders\RemisionPermissionsSeeder;
use Database\Seeders\SecuritySeeder;
use Database\Seeders\SprintCuatroPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsaMysqlSprintCuatro;
use Tests\TestCase;

class SprintCuatroCircuitoFinancieroTest extends TestCase
{
    use RefreshDatabase, UsaMysqlSprintCuatro;

    private const FECHA = '2026-12-01';

    private Medico $medico;

    private Paciente $paciente;

    private Eps $eps;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->comprobarMysqlSprintCuatro();
            $this->assertSame('medisoft_s4_test_integracion', DB::getDatabaseName());

            return;
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::getDatabaseName());
    }

    public function test_circuitos_de_una_paciente_con_pago_particular_cuotas_positiva_exenta_y_pendiente(): void
    {
        $this->travelTo(Carbon::parse(self::FECHA.' 07:00', 'America/Bogota'));
        Storage::fake('soportes_eps');
        $this->seed([
            SecuritySeeder::class, EpsPermissionsSeeder::class, RemisionPermissionsSeeder::class, CitaPermissionsSeeder::class,
            CitaEpsPermissionsSeeder::class, AtencionMedicaPermissionsSeeder::class, CicloClinicoPermissionsSeeder::class,
            LiquidacionParticularPermissionsSeeder::class, PagoParticularPermissionsSeeder::class,
            ComprobanteParticularPermissionsSeeder::class, HistorialPagosPermissionsSeeder::class, SprintCuatroPermissionsSeeder::class,
        ]);
        $actor = User::factory()->for(Rol::where('nombre', 'Administrador')->sole())->create();
        $this->medico = $actor->medico()->create(['registro_profesional' => 'DEMO-S4', 'especialidad' => 'General']);
        $this->actingAs($actor);
        $this->paciente = Paciente::factory()->create();
        $this->paciente->historiaClinica()->create(['fecha_apertura' => now()]);
        Departamento::create(['codigo' => '76', 'nombre' => 'Valle del Cauca']);
        Municipio::create(['codigo' => '76001', 'departamento_codigo' => '76', 'nombre' => 'Cali', 'tipo_territorial' => 'Municipio']);
        $this->post(route('eps.store'), [
            'nit' => 'DEMO-S4', 'nombre' => 'EPS ficticia del circuito', 'telefono' => '3000000000',
            'correo_electronico' => 'eps@example.test', 'direccion' => 'Sede ficticia', 'departamento_codigo' => '76',
            'municipio_codigo' => '76001', 'estado' => 'ACTIVA',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->eps = Eps::where('nit', 'DEMO-S4')->sole();
        DisponibilidadMedica::factory()->for($this->medico)->create(['fecha' => self::FECHA]);

        $particular = $this->liquidar($this->atender('08:00', false), 'pagos-particulares.liquidaciones');
        $pago = $this->registrar($particular, false);
        $this->comprobante($pago, false, 'REGISTRADO');
        $this->assertTotales('53000.25', '0.00', 1);
        $this->post(route('pagos-particulares.anulaciones.store'), ['numero_recibo' => $pago, 'motivo_anulacion' => 'Corrección ficticia', 'confirmacion' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTotales('0.00', '0.00', 1);
        $this->comprobante($pago, false, 'ANULADO');
        $reemplazoPago = $this->registrar($particular, false);
        $this->assertNotSame($pago, $reemplazoPago);

        config(['medisoft.valor_cuota_demo' => '10000.00']);
        $positiva = $this->liquidar($this->atender('08:30', true), 'cuotas.liquidaciones');
        $numero = $this->registrar($positiva, true);
        $this->comprobante($numero, true, 'REGISTRADO');
        $this->get(route('recaudos.consultas.index', ['eps_id' => $this->eps->id]))->assertOk()->assertSee($numero);
        $tramite = $this->radicar($positiva);
        $this->post(route('recaudos.anulaciones.anular'), ['numero_comprobante' => $numero, 'motivo_anulacion' => 'Corrección ficticia EPS', 'confirmacion' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('RADICADO', $tramite->fresh()->estado);
        $this->assertSame('PENDIENTE_PAGO', $positiva->fresh()->estadoCuota());
        $this->comprobante($numero, true, 'ANULADO');
        $reemplazoCuota = $this->registrar($positiva, true);
        $this->assertNotSame($numero, $reemplazoCuota);
        $this->decidir($tramite, 'ACEPTADO');

        config(['medisoft.valor_cuota_demo' => '0.00']);
        $exenta = $this->liquidar($this->atender('09:00', true), 'cuotas.liquidaciones');
        $this->assertSame('EXENTA', $exenta->estadoCuota());
        $this->postJson(route('cuotas.recaudos.store', $exenta->id), ['valor_recaudado' => '0.00'])->assertUnprocessable();
        $this->assertFalse($exenta->recaudos()->exists());
        $rechazado = $this->radicar($exenta);
        $this->decidir($rechazado, 'RECHAZADO');
        $this->assertSame('Documento ficticio incompleto', $rechazado->decisiones()->where('estado_nuevo', 'RECHAZADO')->sole()->observacion);

        config(['medisoft.valor_cuota_demo' => '10000.00']);
        $pendiente = $this->liquidar($this->atender('09:30', true), 'cuotas.liquidaciones');
        $this->radicar($pendiente);
        $this->assertSame('PENDIENTE_PAGO', $pendiente->estadoCuota());
        $this->assertFalse($pendiente->recaudos()->exists());
        $this->assertTotales('53000.25', '10000.00', 4);
        $this->assertDatabaseCount('pagos_particulares', 2);
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 2);
    }

    private function atender(string $hora, bool $eps): AtencionMedica
    {
        $datos = ['paciente_id' => $this->paciente->id, 'medico_id' => $this->medico->id, 'fecha' => self::FECHA,
            'hora_inicio' => $hora, 'motivo_consulta' => 'Control ficticio', 'confirmacion' => '1'];
        if ($eps) {
            $this->post(route('remisiones.store'), ['paciente_id' => $this->paciente->id, 'eps_id' => $this->eps->id, 'numero_remision' => 'DEMO-'.$hora,
                'fecha_remision' => self::FECHA, 'vigencia_hasta' => self::FECHA, 'servicio_autorizado' => 'Consulta de prueba'])->assertSessionHasNoErrors()->assertRedirect();
            $remision = RemisionEps::where('numero_remision', 'DEMO-'.$hora)->sole();
            $datos['remision_id'] = $remision->id;
        } else {
            $datos['valor_base'] = '53000.25';
        }

        $this->post(route($eps ? 'citas.eps.store' : 'citas.store'), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $cita = Cita::where('paciente_id', $this->paciente->id)->latest('id')->firstOrFail();
        $this->travelTo(Carbon::parse(self::FECHA.' '.$hora, 'America/Bogota'));
        $this->post(route('atenciones.store', $cita))->assertSessionHasNoErrors()->assertRedirect();
        $atencion = AtencionMedica::where('cita_id', $cita->id)->sole();
        foreach (['motivo' => 'motivo_consulta', 'diagnostico' => 'diagnostico_principal'] as $paso => $campo) {
            $this->patch(route('atenciones.clinica.'.$paso, $atencion), [$campo => 'Registro clínico ficticio', 'version' => $atencion->refresh()->versionClinica($campo)])
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->post(route('atenciones.clinica.finalizar', $atencion), ['confirmacion' => '1', 'version' => $atencion->refresh()->versionClinica('cierre')])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('ATENDIDA', $cita->fresh()->estado);
        if ($eps) {
            $this->assertSame('USADA', $remision->fresh()->estado);
        }

        return $atencion->refresh();
    }

    private function liquidar(AtencionMedica $atencion, string $modulo): Liquidacion
    {
        $version = $this->get(route($modulo.'.show', $atencion->id))->assertOk()->viewData('version');
        $this->post(route($modulo.'.store', $atencion->id), ['confirmacion' => '1', 'version_importe' => $version])->assertSessionHasNoErrors()->assertRedirect();

        return Liquidacion::where('atencion_medica_id', $atencion->id)->sole();
    }

    private function registrar(Liquidacion $liq, bool $cuota): string
    {
        $modulo = $cuota ? 'cuotas.recaudos' : 'pagos-particulares.pagos';
        $form = $this->get(route($modulo.'.show', $liq->id))->assertOk();
        $this->post(route($modulo.'.store', $liq->id), [
            'clave_envio' => $form->viewData('clave'), 'intencion' => $form->viewData('intencion'), 'confirmacion' => '1',
            ($cuota ? 'valor_recaudado' : 'valor_pagado') => $liq->valor_total, ($cuota ? 'fecha_recaudo' : 'fecha_pago') => self::FECHA,
            'metodo_pago' => 'EFECTIVO',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $cuota ? $liq->recaudoVigente()->sole()->numero_comprobante : $liq->pagoVigente()->sole()->numero_recibo;
    }

    private function comprobante(string $numero, bool $cuota, string $estado): void
    {
        $ruta = $cuota ? 'recaudos.comprobantes.buscar' : 'pagos-particulares.comprobantes.buscar';
        $this->get(route($ruta, [($cuota ? 'numero_comprobante' : 'numero_recibo') => $numero]))->assertOk()->assertSee($numero)->assertSee($estado);
    }

    private function radicar(Liquidacion $liquidacion): TramiteCobroEps
    {
        $this->post(route('tramites-eps.creacion.store', $liquidacion->atencion_medica_id), ['confirmacion' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $tramite = TramiteCobroEps::where('atencion_medica_id', $liquidacion->atencion_medica_id)->sole();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgKE8DAAFYAN54eKUiAAAAAElFTkSuQmCC', true);
        $this->post(route('tramites-eps.soportes.store', $tramite), ['confirmacion' => '1', 'archivo' => UploadedFile::fake()->createWithContent('constancia.png', $png), 'tipo_soporte' => 'AUTORIZACION'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('tramites-eps.radicaciones.store', $tramite), ['confirmacion' => '1', 'numero_radicado' => 'SIM-'.$tramite->id, 'fecha_radicacion' => self::FECHA])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('RADICADO', $tramite->refresh()->estado);

        return $tramite;
    }

    private function decidir(TramiteCobroEps $tramite, string $decision): void
    {
        $this->post(route('tramites-eps.estados.store', $tramite), ['confirmacion' => '1', 'estado_anterior' => 'RADICADO', 'nuevo_estado' => $decision, 'observacion' => 'Documento ficticio incompleto'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('tramites-eps.estados.store', $tramite), ['confirmacion' => '1', 'estado_anterior' => $decision, 'nuevo_estado' => 'CERRADO', 'observacion' => 'Cierre administrativo'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('CERRADO', $tramite->refresh()->estado);
    }

    private function assertTotales(string $particular, string $cuota, int $cantidad): void
    {
        $historial = $this->get(route('pacientes.historial-pagos.resultados', [$this->paciente->id, 'fecha_inicial' => self::FECHA, 'fecha_final' => self::FECHA]))
            ->assertOk()->viewData('historial');
        $this->assertSame([$particular, $cuota, $cantidad], [$historial->totalParticular, $historial->totalCuotaModeradora, $historial->movimientos->total()]);
    }
}
