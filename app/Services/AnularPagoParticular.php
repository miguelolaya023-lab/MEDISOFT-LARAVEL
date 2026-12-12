<?php

namespace App\Services;

use App\Models\AtencionMedica;
use App\Models\Liquidacion;
use App\Models\PagoParticular;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AnularPagoParticular
{
    public function __construct(private readonly ContextoAtencionClinica $contexto, private readonly RegistrarPagoParticular $pagos) {}

    public function buscar(string $numero): PagoParticular
    {
        $pago = PagoParticular::query()->where('numero_recibo', $numero)->firstOrFail();
        $liquidacion = $pago->liquidacion;
        abort_unless($liquidacion !== null && $pago->valor_pagado === $liquidacion->valor_total, 404);
        $atencion = $this->pagos->consultar($liquidacion);
        $liquidacion->setRelation('atencion', $atencion);

        return $pago;
    }

    public function anular(User $actor, string $numero, string $motivo): void
    {
        $pago = $this->buscar($numero);
        $this->contexto->escribir($actor, $pago->liquidacion->atencion, 'anularPagoParticular', function (AtencionMedica $actual, User $responsable) use ($pago, $numero, $motivo): string {
            $liquidacion = Liquidacion::query()->lockForUpdate()->findOrFail($pago->liquidacion_id);
            $this->pagos->exigirParticular($liquidacion, $actual);
            $registro = $liquidacion->pagosParticulares()->where('numero_recibo', $numero)->lockForUpdate()->findOrFail($pago->id);
            abort_unless($registro->valor_pagado === $liquidacion->valor_total, 409);
            if ($registro->estado !== 'REGISTRADO') {
                throw ValidationException::withMessages(['estado' => 'El pago ya fue anulado.']);
            }
            $registro->estado = 'ANULADO';
            $registro->fecha_anulacion = now();
            $registro->motivo_anulacion = $motivo;
            $registro->anulado_por = $responsable->id;
            throw_unless($registro->save(), RuntimeException::class, 'No se pudo guardar la anulación.');
            AuditarOperacionFinanciera::registrar($responsable, $registro, 'PAGO_PARTICULAR_ANULADO', 'Se anuló el pago particular.');

            return (string) $registro->id;
        });
    }
}
