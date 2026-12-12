<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultarRecaudosRequest;
use App\Services\ConsultarRecaudos;
use Illuminate\Http\Response;

class ConsultaRecaudoController extends Controller
{
    public function __invoke(ConsultarRecaudosRequest $request, ConsultarRecaudos $consulta): Response
    {
        $filtros = array_filter($request->safe()->except('page'), static fn ($valor): bool => $valor !== null);

        return response()->view('recaudos.consulta', ['filtros' => $filtros] + $consulta->consultar($filtros));
    }
}
