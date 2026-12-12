<?php

namespace App\Services;

use App\Models\Paciente;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ConsultarHistorialPagos
{
    public function __construct(private readonly ConsultarPagosParticulares $particulares, private readonly ConsultarRecaudos $recaudos) {}

    /** @param array{fecha_inicial:string,fecha_final:string,estado?:string,tipo_cobro?:string} $filtros */
    public function consultar(Paciente $paciente, array $filtros): HistorialPagosResultado
    {
        return DB::transaction(function () use ($paciente, $filtros): HistorialPagosResultado {
            $tipo = $filtros['tipo_cobro'] ?? null;
            $pagos = $this->particulares->filtrada($filtros)->where('cita.paciente_id', $paciente->id)->toBase();
            $cuotas = $this->recaudos->filtrada($filtros)->where('cita.paciente_id', $paciente->id)->toBase();

            $totalParticular = $tipo === 'CUOTA_MODERADORA' ? '0.00' : TotalMonetario::sumar(
                (clone $pagos)->where('pagos_particulares.estado', 'REGISTRADO'), 'pagos_particulares.valor_pagado'
            );
            $totalCuota = $tipo === 'PARTICULAR' ? '0.00' : TotalMonetario::sumar(
                (clone $cuotas)->where('recaudo.estado', 'REGISTRADO'), 'recaudo.valor_recaudado'
            );

            $pagos->selectRaw("pagos_particulares.id, DATE(pagos_particulares.fecha_pago) AS fecha, 'PARTICULAR' AS tipo,
                pagos_particulares.numero_recibo AS comprobante, CAST(pagos_particulares.valor_pagado AS CHAR) AS valor, pagos_particulares.estado");
            $cuotas->selectRaw("recaudo.id, DATE(recaudo.fecha_recaudo) AS fecha, 'CUOTA_MODERADORA' AS tipo,
                recaudo.numero_comprobante AS comprobante, CAST(recaudo.valor_recaudado AS CHAR) AS valor, recaudo.estado");

            $origen = match ($tipo) {
                'PARTICULAR' => $pagos,
                'CUOTA_MODERADORA' => $cuotas,
                default => $pagos->unionAll($cuotas),
            };
            $movimientos = DB::query()->fromSub($origen, 'movimientos')
                ->orderByDesc('fecha')->orderBy('tipo')->orderByDesc('id')->paginate(20)
                ->through(static fn (object $fila): array => [
                    'id' => (int) $fila->id, 'tipo' => $fila->tipo, 'fecha' => CarbonImmutable::parse($fila->fecha)->format('d/m/Y'),
                    'comprobante' => $fila->comprobante, 'valor' => (string) BigDecimal::of($fila->valor)->toScale(2), 'estado' => $fila->estado,
                ])->appends($filtros);

            return new HistorialPagosResultado($movimientos, $totalParticular, $totalCuota);
        });
    }
}
