<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultaSprintCincoRequest;
use App\Models\Auditoria;
use App\Models\User;
use App\Services\PeriodoLocal;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuditoriaController extends Controller
{
    public function __invoke(ConsultaSprintCincoRequest $request): View
    {
        $filtros = $request->safe()->except('page');
        $datos = DB::transaction(function () use ($filtros): array {
            $consulta = Auditoria::query()->leftJoin('users', 'users.id', '=', 'auditorias.user_id')
                ->select(['auditorias.id', 'auditorias.user_id', 'users.name', 'fecha_hora', 'entidad', 'accion', 'registro_id', 'resultado'])->toBase();
            PeriodoLocal::aplicar($consulta, 'fecha_hora', $filtros);
            foreach (['accion', 'entidad'] as $campo) {
                if (isset($filtros[$campo])) {
                    $consulta->where($campo, $filtros[$campo]);
                }
            }
            if (isset($filtros['usuario'])) {
                if ($filtros['usuario'] === 'SISTEMA') {
                    $consulta->whereNull('auditorias.user_id');
                } else {
                    $consulta->where('auditorias.user_id', $filtros['usuario']);
                }
            }
            $filas = $consulta->orderByDesc('fecha_hora')->orderByDesc('auditorias.id')->paginate(20)
                ->through(static fn (object $e): array => [$e->id, PeriodoLocal::mostrar($e->fecha_hora), $e->user_id === null ? 'SISTEMA' : $e->name.' #'.$e->user_id, $e->entidad, $e->registro_id, $e->accion, $e->resultado])->appends($filtros);
            $usuarios = User::query()->whereIn('id', Auditoria::select('user_id'))->orderBy('name')->get(['id', 'name'])->mapWithKeys(fn (User $u) => [$u->id => $u->name.' #'.$u->id]);
            $selectores = ['usuario' => ['Usuario', ['SISTEMA' => 'SISTEMA'] + $usuarios->all()]];
            foreach (['entidad' => 'Entidad', 'accion' => 'Acción'] as $campo => $titulo) {
                $selectores[$campo] = [$titulo, Auditoria::distinct()->orderBy($campo)->pluck($campo, $campo)];
            }

            return compact('selectores', 'filas');
        });

        return view('informes.auditoria', $datos + compact('filtros') + ['titulo' => 'Auditoría', 'columnas' => ['Evento', 'Fecha y hora', 'Usuario', 'Entidad', 'Registro', 'Acción', 'Resultado'], 'total' => null, 'ficha' => false]);
    }
}
