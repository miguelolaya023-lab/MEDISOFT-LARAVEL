<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperacionTramiteEpsRequest;
use App\Models\TramiteCobroEps;
use App\Services\ArchivosSoporteEps;
use App\Services\GestionarTramiteEps;
use App\Services\LiquidarCuotaModeradora;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TramiteCobroEpsController extends Controller
{
    private const TITULOS = [
        'soportes' => 'Adjuntar soporte de trámite EPS',
        'radicaciones' => 'Registrar radicación simulada',
        'estados' => 'Actualizar estado de trámite EPS',
    ];

    public function __construct(private readonly GestionarTramiteEps $gestion) {}

    public function atenciones(): View
    {
        $atenciones = LiquidarCuotaModeradora::consultaAtenciones()->with(['cita.paciente', 'cita.remision.eps'])
            ->orderByDesc('atenciones_medicas.fecha_hora_fin')->orderByDesc('atenciones_medicas.id')->paginate(20);

        return view('tramites-eps.atenciones', compact('atenciones'));
    }

    public function atencion(string $atencionId): View
    {
        return view('tramites-eps.crear', $this->gestion->consultarAtencion($atencionId));
    }

    public function crear(OperacionTramiteEpsRequest $request, string $atencionId): RedirectResponse
    {
        $this->gestion->crear($request->user(), $atencionId);

        return redirect()->route('tramites-eps.creacion.show', $atencionId);
    }

    public function buscar(Request $request): Response|RedirectResponse
    {
        $modulo = $this->modulo($request);
        $error = null;
        if ($request->has('numero_tramite')) {
            $numero = $request->input('numero_tramite');
            if (! is_string($numero) || ! preg_match('/\ATRM-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/i', $numero)) {
                $error = 'Indique el número completo del trámite.';
            } else {
                $id = TramiteCobroEps::query()->where('numero_tramite', strtoupper($numero))->value('id');
                if ($id !== null) {
                    return redirect()->route("tramites-eps.{$modulo}.show", $id);
                }
                $error = 'No se encontró el trámite solicitado.';
            }
        }

        return response()->view('tramites-eps.buscar', ['modulo' => $modulo, 'titulo' => self::TITULOS[$modulo], 'error' => $error],
            $error === null ? 200 : 422);
    }

    public function mostrar(Request $request, string $tramiteId): View
    {
        $modulo = $this->modulo($request);
        $tramite = $this->gestion->consultarTramite($tramiteId);
        match ($modulo) {
            'soportes' => $tramite->load(['soportes' => fn ($consulta) => $consulta->orderBy('id')]),
            'radicaciones' => $tramite->loadCount('soportes'),
            'estados' => $tramite->load('decisiones'),
        };

        return view('tramites-eps.operacion', ['modulo' => $modulo, 'titulo' => self::TITULOS[$modulo], 'tramite' => $tramite]);
    }

    public function adjuntar(OperacionTramiteEpsRequest $request, string $tramiteId): RedirectResponse
    {
        $this->gestion->adjuntar($request->user(), $tramiteId, $request->file('archivo'), $request->safe()->only(['tipo_soporte', 'observacion']));

        return redirect()->route('tramites-eps.soportes.show', $tramiteId)->with('status', 'Soporte guardado.');
    }

    public function descargar(ArchivosSoporteEps $archivos, string $tramiteId, string $soporteId): StreamedResponse
    {
        $tramite = $this->gestion->consultarTramite($tramiteId);

        return $archivos->descargar($tramite->soportes()->findOrFail($soporteId));
    }

    public function radicar(OperacionTramiteEpsRequest $request, string $tramiteId): RedirectResponse
    {
        $this->gestion->radicar($request->user(), $tramiteId, $request->validated('numero_radicado'), $request->validated('fecha_radicacion'));

        return redirect()->route('tramites-eps.radicaciones.show', $tramiteId)->with('status', 'Radicación simulada registrada.');
    }

    public function actualizar(OperacionTramiteEpsRequest $request, string $tramiteId): RedirectResponse
    {
        $this->gestion->actualizar($request->user(), $tramiteId, $request->validated('estado_anterior'),
            $request->validated('nuevo_estado'), $request->validated('observacion'));

        return redirect()->route('tramites-eps.estados.show', $tramiteId)->with('status', 'Estado del trámite actualizado.');
    }

    private function modulo(Request $request): string
    {
        return explode('.', $request->route()->getName())[1];
    }
}
