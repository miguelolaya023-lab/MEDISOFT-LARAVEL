<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuscarRecaudoRequest;
use App\Services\ConsultarRecaudos;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;

class ComprobanteCuotaController extends Controller
{
    public function index(): View
    {
        return view('recaudos.buscar', ['anulacion' => false]);
    }

    public function buscar(BuscarRecaudoRequest $request, ConsultarRecaudos $consulta): Response
    {
        try {
            $recaudo = $consulta->comprobante($request->validated('numero_comprobante'));
        } catch (ModelNotFoundException) {
            return response()->view('recaudos.buscar', ['anulacion' => false, 'errores' => ['No se encontró el comprobante solicitado.']], 404);
        }

        return response()->view('recaudos.comprobante', compact('recaudo'));
    }
}
