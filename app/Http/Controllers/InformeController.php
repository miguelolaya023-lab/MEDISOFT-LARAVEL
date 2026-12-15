<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultaSprintCincoRequest;
use App\Models\Eps;
use App\Services\ConsultarInformes;
use App\Services\ExportarInforme;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class InformeController extends Controller
{
    public function exportar(ConsultaSprintCincoRequest $request, ExportarInforme $exportar): Response
    {
        return $exportar->generar($request->route('tipo'), $request->validated(), $request->route('formato'));
    }

    public function index(ConsultaSprintCincoRequest $request, ConsultarInformes $informes): View
    {
        $tipo = $request->route('tipo');
        $listado = $request->routeIs('tramites-eps.listado');
        $filtros = $request->safe()->except('page');
        $selectores = [];
        if (in_array($tipo, ['tramites', 'remisiones', 'recaudos'], true)) {
            $selectores['eps_id'] = ['EPS', Eps::orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'nit', 'estado'])->mapWithKeys(fn (Eps $eps) => [$eps->id => $eps->nombre.' · '.$eps->nit.' · '.$eps->estado])];
        }
        if ($tipo === 'tramites') {
            $estados = ConsultaSprintCincoRequest::ESTADOS;
            $selectores['estado'] = ['Estado', array_combine($estados, $estados)];
        }
        if ($tipo === 'atenciones') {
            $selectores['tipo_paciente'] = ['Tipo de paciente al agendar', ['EPS' => 'EPS', 'PARTICULAR' => 'Particular']];
        }
        $datos = ['filas' => null, 'total' => null];
        if ($listado || $filtros) {
            $datos = DB::transaction(function () use ($tipo, $filtros, $informes): array {
                $consulta = $informes->consulta($tipo, $filtros);
                $total = $informes->total($tipo, $consulta);
                $filas = $consulta->paginate(20)->through(fn (object $fila) => $informes->fila($tipo, $fila))->appends($filtros);

                return compact('filas', 'total');
            });
        }

        return view('informes.index', $datos + compact('tipo', 'listado', 'filtros', 'selectores') + [
            'titulo' => $listado ? 'Listar trámites EPS' : ConsultarInformes::TITULOS[$tipo],
            'fecha' => ConsultarInformes::FECHAS[$tipo],
            'columnas' => ConsultarInformes::COLUMNAS[$tipo],
        ]);
    }
}
