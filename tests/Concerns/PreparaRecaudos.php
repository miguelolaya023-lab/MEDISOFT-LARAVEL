<?php

namespace Tests\Concerns;

use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\Eps;
use App\Models\Liquidacion;
use App\Models\Paciente;
use App\Models\Permiso;
use App\Models\RecaudoCuotaModeradora;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Support\Str;

trait PreparaRecaudos
{
    private function actorCon(string ...$codigos): User
    {
        $rol = Rol::query()->create(['nombre' => 'QA '.Str::ulid()]);
        foreach ($codigos as $codigo) {
            $rol->permisos()->attach(Permiso::query()->firstOrCreate(['codigo' => $codigo], ['descripcion' => 'Permiso de prueba'])->id);
        }

        return User::factory()->for($rol)->create();
    }

    private function cuota(User $actor, Paciente $paciente, Eps $eps, string $importe = '10000.00'): Liquidacion
    {
        $remision = RemisionEps::factory()->for($eps, 'eps')->for($paciente)->create(['estado' => 'USADA']);
        $cita = Cita::factory()->for($paciente)->for($remision, 'remision')->create([
            'modalidad' => 'EPS', 'valor_base' => null, 'estado' => 'ATENDIDA',
        ]);
        $fin = now()->subDay();
        $atencion = AtencionMedica::factory()->for($cita)->create([
            'fecha_hora_inicio' => $fin->copy()->subMinutes(30), 'fecha_hora_fin' => $fin, 'estado' => 'FINALIZADA',
        ]);

        return Liquidacion::query()->create([
            'atencion_medica_id' => $atencion->id, 'modalidad' => 'EPS', 'valor_total' => $importe,
            'fecha_liquidacion' => now(), 'creado_por' => $actor->id,
        ]);
    }

    private function recaudo(Liquidacion $cuota, array $datos = []): RecaudoCuotaModeradora
    {
        return RecaudoCuotaModeradora::factory()->for($cuota, 'liquidacion')->create($datos + [
            'valor_recaudado' => $cuota->valor_total, 'creado_por' => $cuota->creado_por,
        ])->refresh();
    }

    private function anularDatos(RecaudoCuotaModeradora $recaudo): array
    {
        return ['numero_comprobante' => $recaudo->numero_comprobante, 'motivo_anulacion' => 'Corrección ficticia de caja', 'confirmacion' => '1'];
    }

    private function intencionRecaudo(Liquidacion $cuota): array
    {
        $formulario = $this->get(route('cuotas.recaudos.show', $cuota))->assertOk();

        return [
            'clave_envio' => $formulario->viewData('clave'), 'intencion' => $formulario->viewData('intencion'), 'confirmacion' => '1',
            'valor_recaudado' => $cuota->valor_total, 'fecha_recaudo' => now('America/Bogota')->toDateString(), 'metodo_pago' => 'EFECTIVO',
        ];
    }
}
