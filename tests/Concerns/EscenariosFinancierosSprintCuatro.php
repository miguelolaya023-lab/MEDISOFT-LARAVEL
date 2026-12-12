<?php

namespace Tests\Concerns;

use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\Liquidacion;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\PagoParticularPermissionsSeeder;
use Database\Seeders\SecuritySeeder;
use Database\Seeders\SprintCuatroPermissionsSeeder;

trait EscenariosFinancierosSprintCuatro
{
    private function actorFinanciero(): User
    {
        $this->seed([SecuritySeeder::class, PagoParticularPermissionsSeeder::class, SprintCuatroPermissionsSeeder::class]);
        $actor = User::factory()->for(Rol::query()->where('nombre', 'Administrativo')->sole())->create();
        $this->actingAs($actor);

        return $actor;
    }

    private function atencionFinanciera(bool $eps = true): AtencionMedica
    {
        $campos = [];
        if ($eps) {
            $remision = RemisionEps::factory()->create(['estado' => 'USADA']);
            $campos = ['modalidad' => 'EPS', 'paciente_id' => $remision->paciente_id, 'remision_id' => $remision->id, 'valor_base' => null];
        }
        $cita = Cita::factory()->create(['estado' => 'ATENDIDA'] + $campos);

        return AtencionMedica::factory()->for($cita)->create(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()]);
    }

    /** @return array{confirmacion: string, version_importe: string} */
    private function confirmacionCuota(AtencionMedica $atencion, string $valor = '10000.00'): array
    {
        config(['medisoft.valor_cuota_demo' => $valor]);
        $formulario = $this->get(route('cuotas.liquidaciones.show', $atencion))->assertOk()->assertSee($valor.' COP');

        return ['confirmacion' => '1', 'version_importe' => $formulario->viewData('version')];
    }

    private function cuota(AtencionMedica $atencion, string $valor = '10000.00'): Liquidacion
    {
        $this->post(route('cuotas.liquidaciones.store', $atencion), $this->confirmacionCuota($atencion, $valor))->assertRedirect();

        return Liquidacion::query()->where('atencion_medica_id', $atencion->id)->sole();
    }

    private function intencionMovimiento(Liquidacion $liquidacion, bool $eps = true): array
    {
        $prefijo = $eps ? 'cuotas.recaudos.' : 'pagos-particulares.pagos.';
        $formulario = $this->get(route($prefijo.'show', $liquidacion))->assertOk();

        return [
            'confirmacion' => '1', 'clave_envio' => $formulario->viewData('clave'), 'intencion' => $formulario->viewData('intencion'),
            $eps ? 'fecha_recaudo' : 'fecha_pago' => now('America/Bogota')->toDateString(),
            $eps ? 'valor_recaudado' : 'valor_pagado' => $liquidacion->valor_total,
            'metodo_pago' => 'EFECTIVO', 'observacion' => 'Observación ficticia privada.',
        ];
    }

    private function liquidacionParticular(User $actor): Liquidacion
    {
        return Liquidacion::query()->create(['atencion_medica_id' => $this->atencionFinanciera(false)->id, 'modalidad' => 'PARTICULAR',
            'valor_total' => '80000.00', 'fecha_liquidacion' => now(), 'creado_por' => $actor->id]);
    }
}
