<?php

namespace App\Services;

use App\Models\RemisionEps;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ConsultarInformes
{
    public const TITULOS = ['atenciones' => 'Atenciones', 'ingresos' => 'Ingresos particulares', 'recaudos' => 'Recaudos de cuota moderadora', 'remisiones' => 'Remisiones por EPS', 'tramites' => 'Trámites EPS'];

    public const COLUMNAS = [
        'atenciones' => ['Inicio', 'Paciente', 'Tipo al agendar', 'Tipo de atención', 'Estado'],
        'ingresos' => ['Recibo', 'Pago', 'Paciente', 'Método', 'Valor (COP)', 'Estado'],
        'recaudos' => ['Comprobante', 'Recaudo', 'Paciente', 'EPS', 'Valor (COP)', 'Estado'],
        'remisiones' => ['Número', 'Paciente', 'EPS', 'Emisión', 'Vigencia hasta', 'Estado'],
        'tramites' => ['Número de trámite', 'Paciente', 'EPS', 'Creación', 'Radicación', 'Estado']];

    public const FECHAS = ['atenciones' => 'inicio de atención', 'ingresos' => 'pago', 'recaudos' => 'recaudo', 'remisiones' => 'emisión de la remisión', 'tramites' => 'creación del trámite'];

    public function __construct(private readonly ConsultarPagosParticulares $pagos, private readonly ConsultarRecaudos $recaudos) {}

    public function consulta(string $tipo, array $filtros): Builder
    {
        return match ($tipo) {
            'atenciones' => $this->atenciones($filtros),
            'ingresos' => $this->pagos->filtrada($filtros)->toBase()
                ->select('pagos_particulares.numero_recibo', 'pagos_particulares.fecha_pago', 'paciente.nombres', 'paciente.apellidos', 'pagos_particulares.metodo_pago', 'pagos_particulares.estado')
                ->selectRaw('CAST(pagos_particulares.valor_pagado AS CHAR) AS valor')->orderByDesc('pagos_particulares.fecha_pago')->orderByDesc('pagos_particulares.id'),
            'recaudos' => $this->recaudos->filtrada($filtros)->toBase()
                ->select('recaudo.numero_comprobante', 'recaudo.fecha_recaudo', 'paciente.nombres', 'paciente.apellidos', 'eps.nombre', 'recaudo.estado')
                ->selectRaw('CAST(recaudo.valor_recaudado AS CHAR) AS valor')->orderByDesc('recaudo.fecha_recaudo')->orderByDesc('recaudo.id'),
            'remisiones' => $this->remisiones($filtros),
            'tramites' => $this->tramites($filtros),
        };
    }

    public function total(string $tipo, Builder $consulta): ?string
    {
        $base = (clone $consulta)->reorder()->select([]);

        return match ($tipo) {
            'ingresos' => TotalMonetario::sumar($base->where('pagos_particulares.estado', 'REGISTRADO'), 'pagos_particulares.valor_pagado'),
            'recaudos' => TotalMonetario::sumar($base->where('recaudo.estado', 'REGISTRADO'), 'recaudo.valor_recaudado'),
            default => null,
        };
    }

    private function atenciones(array $filtros): Builder
    {
        $consulta = DB::table('atenciones_medicas as a')->join('citas as c', 'c.id', '=', 'a.cita_id')->join('pacientes as p', 'p.id', '=', 'c.paciente_id')
            ->select('a.fecha_hora_inicio', 'p.nombres', 'p.apellidos', 'c.tipo_paciente_al_agendar', 'c.modalidad', 'a.estado')
            ->orderByDesc('a.fecha_hora_inicio')->orderByDesc('a.id');
        PeriodoLocal::aplicar($consulta, 'a.fecha_hora_inicio', $filtros);
        if (isset($filtros['tipo_paciente'])) {
            $consulta->where('c.tipo_paciente_al_agendar', $filtros['tipo_paciente']);
        }

        return $consulta;
    }

    private function remisiones(array $filtros): Builder
    {
        $consulta = DB::table('remisiones_eps as r')->join('eps', 'eps.id', '=', 'r.eps_id')->join('pacientes as p', 'p.id', '=', 'r.paciente_id')
            ->select('r.numero_remision', 'p.nombres', 'p.apellidos', 'eps.nombre', 'eps.nit', 'r.fecha_remision', 'r.vigencia_hasta', 'r.estado')
            ->where('r.fecha_remision', '>=', $filtros['fecha_inicial'])->where('r.fecha_remision', '<', CarbonImmutable::parse($filtros['fecha_final'])->addDay()->toDateString())
            ->orderByDesc('r.fecha_remision')->orderByDesc('r.id');
        if (isset($filtros['eps_id'])) {
            $consulta->where('r.eps_id', $filtros['eps_id']);
        }

        return $consulta;
    }

    private function tramites(array $filtros): Builder
    {
        $consulta = DB::table('tramites_cobro_eps as t')->join('eps', 'eps.id', '=', 't.eps_id')
            ->join('atenciones_medicas as a', 'a.id', '=', 't.atencion_medica_id')
            ->join('citas as c', 'c.id', '=', 'a.cita_id')->join('pacientes as p', 'p.id', '=', 'c.paciente_id')
            ->select('t.numero_tramite', 'p.nombres', 'p.apellidos', 'eps.nombre', 't.fecha_creacion', 't.fecha_radicacion', 't.estado')
            ->orderByDesc('t.fecha_creacion')->orderByDesc('t.id');
        PeriodoLocal::aplicar($consulta, 't.fecha_creacion', $filtros);
        if (isset($filtros['eps_id'])) {
            $consulta->where('t.eps_id', $filtros['eps_id']);
        }
        if (isset($filtros['estado'])) {
            $consulta->where('t.estado', $filtros['estado']);
        }

        return $consulta;
    }

    /** @return list<string> */
    public function fila(string $tipo, object $fila): array
    {
        $paciente = trim($fila->nombres.' '.$fila->apellidos);

        return match ($tipo) {
            'atenciones' => [PeriodoLocal::mostrar($fila->fecha_hora_inicio), $paciente, $fila->tipo_paciente_al_agendar, $fila->modalidad, $fila->estado],
            'ingresos' => [$fila->numero_recibo, substr($fila->fecha_pago, 0, 10), $paciente, $fila->metodo_pago, (string) BigDecimal::of($fila->valor)->toScale(2), $fila->estado],
            'recaudos' => [$fila->numero_comprobante, substr($fila->fecha_recaudo, 0, 10), $paciente, $fila->nombre, (string) BigDecimal::of($fila->valor)->toScale(2), $fila->estado],
            'remisiones' => [$fila->numero_remision, $paciente, $fila->nombre.' · '.$fila->nit, substr($fila->fecha_remision, 0, 10), substr($fila->vigencia_hasta, 0, 10), (new RemisionEps)->newFromBuilder((array) $fila)->estadoActual()],
            'tramites' => [$fila->numero_tramite, $paciente, $fila->nombre, PeriodoLocal::mostrar($fila->fecha_creacion), $fila->fecha_radicacion ?? '', $fila->estado],
        };
    }
}
