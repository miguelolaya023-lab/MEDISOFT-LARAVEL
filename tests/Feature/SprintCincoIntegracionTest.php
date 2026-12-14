<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\TramiteCobroEps;
use Database\Seeders\HistoriaClinicaPermissionsSeeder;
use Database\Seeders\SprintCincoPermissionsSeeder;
use Tests\Concerns\CircuitoFinanciero;
use Tests\Concerns\UsaMysqlSprintCinco;
use Tests\TestCase;

class SprintCincoIntegracionTest extends TestCase
{
    use CircuitoFinanciero, UsaMysqlSprintCinco;

    public function test_circuito_particular_y_eps_hasta_exportacion_y_auditoria(): void
    {
        $this->ejecutarCircuitoFinanciero();
        $this->seed([SprintCincoPermissionsSeeder::class, HistoriaClinicaPermissionsSeeder::class]);
        $this->get(route('pacientes.historia.show', $this->paciente))->assertOk();
        $periodo = ['fecha_inicial' => self::FECHA, 'fecha_final' => self::FECHA];
        $cantidad = Auditoria::count();
        $this->get(route('tramites-eps.listado', $periodo))->assertOk()->assertViewHas('filas', fn ($p) => $p->total() === 3);
        foreach (TramiteCobroEps::with('decisiones')->get() as $tramite) {
            $ficha = $this->get(route('tramites-eps.consulta', ['numero_tramite' => $tramite->numero_tramite]))->assertOk()->assertSee($tramite->numero_radicado);
            foreach ($tramite->decisiones as $decision) {
                $ficha->assertSee($decision->estado_nuevo)->assertSee($decision->observacion);
            }
        }
        foreach (['atenciones' => [4, null], 'ingresos' => [2, '53000.25'], 'recaudos' => [2, '10000.00'], 'remisiones' => [3, null], 'tramites' => [3, null]] as $tipo => [$n, $total]) {
            $vista = $this->get(route('informes.'.$tipo, $periodo))->assertOk()->assertDontSee('Registro clínico ficticio');
            $this->assertSame($total, $vista->viewData('total'));
            $this->assertSame($n, $vista->viewData('filas')->total());
            $csv = $this->get(route('informes.'.$tipo.'.exportar', ['formato' => 'csv'] + $periodo))->assertOk()->streamedContent();
            if ($total !== null) {
                $this->assertStringContainsString('ANULADO', $csv);
                $this->assertStringContainsString('"Total vigente (COP)";'.$total, $csv);
            }
            foreach ($vista->viewData('filas') as $i => $fila) {
                $this->assertSame($fila, str_getcsv(explode("\r\n", $csv)[$i + 1], ';', '"', ''));
            }
        }
        foreach (['TRAMITE_EPS_CREADO', 'PAGO_PARTICULAR_REGISTRADO', 'RECAUDO_REGISTRADO'] as $accion) {
            $this->get(route('auditoria.index', ['accion' => $accion] + $periodo))->assertOk()->assertViewHas('filas', fn ($p) => $p->total() > 0 && $p->first()[5] === $accion);
        }
        $this->assertSame($cantidad, Auditoria::count());
    }
}
