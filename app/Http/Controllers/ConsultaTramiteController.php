<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultaSprintCincoRequest;
use App\Models\Eps;
use App\Models\TramiteCobroEps;
use App\Services\GestionarTramiteEps;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ConsultaTramiteController extends Controller
{
    public function __invoke(ConsultaSprintCincoRequest $request, GestionarTramiteEps $gestion): View
    {
        $filtros = array_filter($request->validated(), fn ($valor) => $valor !== null);
        $ambiguo = false;
        $tramite = DB::transaction(function () use ($filtros, $gestion, $request, &$ambiguo): ?TramiteCobroEps {
            if (! $filtros) {
                return null;
            }
            $ids = TramiteCobroEps::where($filtros)->limit(2)->pluck('id');
            if ($ids->count() > 1) {
                $ambiguo = true;

                return null;
            }
            if ($ids->isEmpty()) {
                return null;
            }
            $ficha = $gestion->consultarTramite((string) $ids->first())->load('decisiones');
            if ($request->user()->can('adjuntarSoporteEps')) {
                $ficha->load('soportes');
            }

            return $ficha;
        });
        $entidades = Eps::orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'nit', 'estado']);

        return view('tramites-eps.consulta', compact('entidades', 'filtros', 'tramite', 'ambiguo'));
    }
}
