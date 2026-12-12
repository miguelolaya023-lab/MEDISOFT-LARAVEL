<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnularPagoParticularRequest;
use App\Http\Requests\BuscarAnulacionPagoRequest;
use App\Services\AnularPagoParticular;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class AnulacionPagoParticularController extends Controller
{
    public function index(): View
    {
        return view('pagos-particulares.anulaciones.index');
    }

    public function buscar(BuscarAnulacionPagoRequest $request, AnularPagoParticular $servicio): View|Response
    {
        try {
            $pago = $servicio->buscar($request->validated('numero_recibo'));
        } catch (ModelNotFoundException) {
            return response()->view('pagos-particulares.anulaciones.index', ['error' => 'No se encontró el recibo solicitado.'], 404);
        }

        return view('pagos-particulares.anulaciones.index', compact('pago'));
    }

    public function store(AnularPagoParticularRequest $request, AnularPagoParticular $servicio): RedirectResponse
    {
        $numero = $request->validated('numero_recibo');
        $servicio->anular($request->user(), $numero, $request->validated('motivo_anulacion'));

        return redirect()->route('pagos-particulares.anulaciones.buscar', ['numero_recibo' => $numero])->with('status', 'Pago anulado.');
    }
}
