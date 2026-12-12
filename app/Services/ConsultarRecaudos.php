<?php

namespace App\Services;

use App\Models\Eps;
use App\Models\RecaudoCuotaModeradora;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConsultarRecaudos
{
    /**
     * @param  array{fecha_inicial?:string,fecha_final?:string,eps_id?:int|string,estado?:string}  $filtros
     * @return Builder<RecaudoCuotaModeradora>
     */
    public function filtrada(array $filtros = []): Builder
    {
        $consulta = RecaudoCuotaModeradora::query()->from('recaudos_cuota_moderadora as recaudo')
            ->join('liquidaciones as liquidacion', 'liquidacion.id', '=', 'recaudo.liquidacion_id')
            ->join('atenciones_medicas as atencion', 'atencion.id', '=', 'liquidacion.atencion_medica_id')
            ->join('citas as cita', 'cita.id', '=', 'atencion.cita_id')
            ->join('historias_clinicas as historia', 'historia.id', '=', 'atencion.historia_clinica_id')
            ->join('pacientes as paciente', 'paciente.id', '=', 'cita.paciente_id')
            ->join('remisiones_eps as remision', 'remision.id', '=', 'cita.remision_id')
            ->join('eps', 'eps.id', '=', 'remision.eps_id')
            ->where('liquidacion.modalidad', 'EPS')->where('cita.modalidad', 'EPS')->where('remision.estado', 'USADA')
            ->where('atencion.estado', 'FINALIZADA')->whereNotNull('atencion.fecha_hora_fin')->where('cita.estado', 'ATENDIDA')
            ->whereColumn('cita.paciente_id', 'remision.paciente_id')->whereColumn('cita.paciente_id', 'historia.paciente_id')
            ->whereColumn('cita.medico_id', 'atencion.medico_id')->whereColumn('recaudo.valor_recaudado', 'liquidacion.valor_total')
            ->where('liquidacion.valor_total', '>', 0);

        if (isset($filtros['fecha_inicial'], $filtros['fecha_final'])) {
            if (DB::getDriverName() === 'sqlite') {
                $consulta->whereDate('recaudo.fecha_recaudo', '>=', $filtros['fecha_inicial'])
                    ->whereDate('recaudo.fecha_recaudo', '<=', $filtros['fecha_final']);
            } else {
                $consulta->whereBetween('recaudo.fecha_recaudo', [$filtros['fecha_inicial'], $filtros['fecha_final']]);
            }
        }
        if (isset($filtros['eps_id'])) {
            $consulta->where('eps.id', $filtros['eps_id']);
        }
        if (isset($filtros['estado'])) {
            $consulta->where('recaudo.estado', $filtros['estado']);
        }

        return $consulta;
    }

    public function comprobante(string $numero): RecaudoCuotaModeradora
    {
        return $this->filtrada()->where('recaudo.numero_comprobante', $numero)->firstOrFail([
            'recaudo.id', 'recaudo.liquidacion_id', 'recaudo.numero_comprobante', 'recaudo.valor_recaudado',
            'recaudo.fecha_recaudo', 'recaudo.metodo_pago', 'recaudo.estado', 'eps.nombre as eps_nombre',
            'paciente.nombres', 'paciente.apellidos',
        ]);
    }

    /**
     * @param  array{fecha_inicial?:string,fecha_final?:string,eps_id?:int|string,estado?:string}  $filtros
     * @return array{total:string,recaudos:LengthAwarePaginator,entidades:Collection}
     */
    public function consultar(array $filtros): array
    {
        return DB::transaction(function () use ($filtros): array {
            $consulta = $this->filtrada($filtros);

            return [
                'total' => TotalMonetario::sumar((clone $consulta)->where('recaudo.estado', 'REGISTRADO')->toBase(), 'recaudo.valor_recaudado'),
                'recaudos' => $consulta->orderByDesc('recaudo.fecha_recaudo')->orderByDesc('recaudo.id')
                    ->paginate(20, ['recaudo.numero_comprobante', 'recaudo.valor_recaudado', 'recaudo.fecha_recaudo',
                        'recaudo.estado', 'paciente.nombres', 'paciente.apellidos', 'eps.nombre as eps_nombre'])->appends($filtros),
                'entidades' => Eps::query()->where('estado', 'ACTIVA')
                    ->orWhereIn('id', $this->filtrada()->select('eps.id')->toBase())
                    ->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'nit', 'estado']),
            ];
        });
    }
}
