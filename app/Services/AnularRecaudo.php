<?php

namespace App\Services;

use App\Models\AtencionMedica;
use App\Models\Liquidacion;
use App\Models\RecaudoCuotaModeradora;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AnularRecaudo
{
    public function __construct(private readonly ContextoAtencionClinica $contexto, private readonly ConsultarRecaudos $consulta) {}

    public function anular(User $actor, string $numero, string $motivo): void
    {
        $referencia = $this->consulta->comprobante($numero);
        $atencion = $referencia->liquidacion->atencion;

        $this->contexto->escribir($actor, $atencion, 'anularRecaudo', function (AtencionMedica $actual, User $responsable) use ($referencia, $numero, $motivo): string {
            $liquidacion = Liquidacion::query()->where('atencion_medica_id', $actual->id)->lockForUpdate()->findOrFail($referencia->liquidacion_id);
            $recaudo = RecaudoCuotaModeradora::query()->where('liquidacion_id', $liquidacion->id)
                ->where('numero_comprobante', $numero)->lockForUpdate()->findOrFail($referencia->id);

            LiquidarCuotaModeradora::exigirAtencion($actual);
            abort_unless($liquidacion->modalidad === 'EPS' && $recaudo->valor_recaudado === $liquidacion->valor_total
                && $liquidacion->valor_total !== '0.00', 409);

            if ($recaudo->estado !== 'REGISTRADO') {
                throw ValidationException::withMessages(['estado' => 'El recaudo ya se encuentra anulado.']);
            }

            $fecha = now();
            $recaudo->forceFill(['estado' => 'ANULADO', 'motivo_anulacion' => $motivo, 'anulado_por' => $responsable->id, 'fecha_anulacion' => $fecha]);
            throw_unless($recaudo->save(), RuntimeException::class, 'No fue posible anular el recaudo.');
            AuditarOperacionFinanciera::registrar($responsable, $recaudo, 'RECAUDO_CUOTA_ANULADO', 'Se anuló el recaudo de cuota moderadora.');

            return (string) $recaudo->id;
        }, bloquearRemision: true);
    }
}
