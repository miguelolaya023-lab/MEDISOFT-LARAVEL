<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmarLiquidacionCuotaRequest;
use App\Models\AtencionMedica;
use App\Services\LiquidarCuotaModeradora;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LiquidacionCuotaController extends Controller
{
    public function __construct(private readonly LiquidarCuotaModeradora $liquidar) {}

    public function index(): View
    {
        return view('cuotas.liquidaciones.index', ['atenciones' => $this->liquidar->listar()]);
    }

    public function show(Request $request, string $atencionId): View
    {
        return view('cuotas.liquidaciones.show', $this->liquidar->consultar($request->user(), $this->atencion($atencionId)));
    }

    public function store(ConfirmarLiquidacionCuotaRequest $request, string $atencionId): RedirectResponse
    {
        $this->liquidar->liquidar($request->user(), $this->atencion($atencionId), $request->validated('version_importe'));

        return redirect()->route('cuotas.liquidaciones.show', $atencionId);
    }

    private function atencion(string $valor): AtencionMedica
    {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return AtencionMedica::query()->findOrFail($id);
    }
}
