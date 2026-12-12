<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarRecaudoCuotaRequest;
use App\Models\Liquidacion;
use App\Models\RecaudoCuotaModeradora;
use App\Services\RegistrarRecaudoCuota;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RecaudoCuotaController extends Controller
{
    public function __construct(private readonly RegistrarRecaudoCuota $recaudos) {}

    public function index(): View
    {
        return view('cuotas.recaudos.index', ['liquidaciones' => $this->recaudos->listar()]);
    }

    public function show(Request $request, string $liquidacionId): View
    {
        $liquidacion = $this->liquidacion($liquidacionId);
        $atencion = $this->recaudos->consultar($liquidacion);
        $recaudo = $liquidacion->recaudos()->orderByDesc('liquidacion_vigente_id')->orderByDesc('id')->first();
        if ($liquidacion->valor_total === '0.00' || $recaudo?->estado === 'REGISTRADO') {
            return view('cuotas.recaudos.resultado', ['liquidacion' => $liquidacion, 'recaudo' => $recaudo, 'atencion' => $atencion]);
        }

        $clave = (string) Str::uuid();

        return view('cuotas.recaudos.show', [
            'liquidacion' => $liquidacion, 'atencion' => $atencion, 'metodos' => RecaudoCuotaModeradora::METODOS,
            'clave' => $clave, 'intencion' => $this->recaudos->firmarIntencion($request->user(), $liquidacion, $clave, $recaudo),
            'desde' => $atencion->fecha_hora_fin->copy()->timezone('America/Bogota')->toDateString(),
            'hoy' => now('America/Bogota')->toDateString(),
        ]);
    }

    public function store(RegistrarRecaudoCuotaRequest $request, string $liquidacionId): RedirectResponse
    {
        $liquidacion = $this->liquidacion($liquidacionId);
        $recaudo = $this->recaudos->registrar($request->user(), $liquidacion, $request->validated());

        return redirect()->route('cuotas.recaudos.resultado', [$liquidacion, $recaudo]);
    }

    public function resultado(string $liquidacionId, string $recaudoId): View
    {
        $liquidacion = $this->liquidacion($liquidacionId);
        $recaudo = $liquidacion->recaudos()->findOrFail($this->idPositivo($recaudoId));

        return view('cuotas.recaudos.resultado', [
            'liquidacion' => $liquidacion, 'recaudo' => $recaudo, 'atencion' => $this->recaudos->consultar($liquidacion),
        ]);
    }

    private function liquidacion(string $id): Liquidacion
    {
        return Liquidacion::query()->findOrFail($this->idPositivo($id));
    }

    private function idPositivo(string $valor): int
    {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
