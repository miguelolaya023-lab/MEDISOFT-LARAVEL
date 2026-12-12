<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnularRecaudoRequest;
use App\Http\Requests\BuscarRecaudoRequest;
use App\Services\AnularRecaudo;
use App\Services\ConsultarRecaudos;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class AnulacionRecaudoController extends Controller
{
    public function index(): View
    {
        return view('recaudos.buscar', ['anulacion' => true]);
    }

    public function buscar(BuscarRecaudoRequest $request, ConsultarRecaudos $consulta): Response
    {
        try {
            $recaudo = $consulta->comprobante($request->validated('numero_comprobante'));
        } catch (ModelNotFoundException) {
            return response()->view('recaudos.buscar', ['anulacion' => true, 'errores' => ['No se encontró el comprobante solicitado.']], 404);
        }

        return response()->view('recaudos.anular', compact('recaudo'));
    }

    public function anular(AnularRecaudoRequest $request, AnularRecaudo $operacion): RedirectResponse|Response
    {
        $numero = $request->validated('numero_comprobante');
        try {
            $operacion->anular($request->user(), $numero, $request->validated('motivo_anulacion'));
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }

            return response()->view('recaudos.buscar', ['anulacion' => true, 'errores' => $error->validator->errors()->all()], 422);
        }

        return redirect()->route('recaudos.anulaciones.buscar', ['numero_comprobante' => $numero]);
    }
}
