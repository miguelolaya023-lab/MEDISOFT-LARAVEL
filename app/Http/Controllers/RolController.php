<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRolRequest;
use App\Http\Requests\UpdateRolRequest;
use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RolController extends Controller
{
    public function index(): View
    {
        $roles = Rol::query()
            ->with(['permisos' => fn ($query) => $query->select(['permisos.id', 'permisos.codigo', 'permisos.descripcion'])->orderBy('permisos.codigo')])
            ->withCount(['usuarios', 'permisos'])
            ->orderBy('nombre')
            ->get();

        return view('roles.index', ['roles' => $roles]);
    }

    public function create(): View
    {
        return view('roles.create', [
            'permisos' => Permiso::query()->orderBy('codigo')->get(['id', 'codigo', 'descripcion']),
        ]);
    }

    public function store(StoreRolRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $permisoIds = array_values(array_map('intval', $datos['permisos'] ?? []));

        try {
            $rol = DB::transaction(function () use ($datos, $permisoIds): Rol {
                $rol = Rol::query()->create([
                    'nombre' => $datos['nombre'],
                    'descripcion' => $datos['descripcion'] ?? null,
                ]);
                $rol->permisos()->sync($permisoIds);

                Auditoria::query()->create([
                    'user_id' => Auth::id(),
                    'accion' => 'ROL_CREADO',
                    'entidad' => 'Rol',
                    'registro_id' => $rol->getKey(),
                    'fecha_hora' => now(),
                    'resultado' => 'EXITO',
                    'descripcion' => 'Rol '.$rol->nombre.' creado con '.count($permisoIds).' permisos.',
                ]);

                return $rol;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un rol con ese nombre.']);
        }

        return redirect()->route('roles.index')->with('status', 'Rol '.$rol->nombre.' creado correctamente.');
    }

    public function edit(Rol $rol): View
    {
        return view('roles.edit', [
            'rol' => $rol->load(['permisos:id', 'usuarios:id,rol_id']),
            'permisos' => Permiso::query()->orderBy('codigo')->get(['id', 'codigo', 'descripcion']),
        ]);
    }

    public function update(UpdateRolRequest $request, Rol $rol): RedirectResponse
    {
        $datos = $request->validated();
        $permisoIds = array_values(array_map('intval', $datos['permisos'] ?? []));

        try {
            DB::transaction(function () use ($rol, $datos, $permisoIds): void {
                Rol::query()->orderBy('id')->lockForUpdate()->get();
                $rol = Rol::query()->lockForUpdate()->findOrFail($rol->getKey());
                $activos = User::query()->where('estado', 'activo')->lockForUpdate()->get();
                $habiaAdministracion = $activos->contains(fn (User $usuario): bool => $usuario->puedeAdministrarUsuarios());

                $rol->update([
                    'nombre' => $datos['nombre'],
                    'descripcion' => $datos['descripcion'] ?? null,
                ]);
                $rol->permisos()->sync($permisoIds);

                if ($habiaAdministracion && ! $activos->contains(fn (User $usuario): bool => $usuario->puedeAdministrarUsuarios())) {
                    throw ValidationException::withMessages([
                        'permisos' => 'Debe conservarse al menos una cuenta administrativa activa con permisos de administración.',
                    ]);
                }

                Auditoria::query()->create([
                    'user_id' => Auth::id(),
                    'accion' => 'ROL_ACTUALIZADO',
                    'entidad' => 'Rol',
                    'registro_id' => $rol->getKey(),
                    'fecha_hora' => now(),
                    'resultado' => 'EXITO',
                    'descripcion' => 'Rol '.$rol->nombre.' actualizado con '.count($permisoIds).' permisos.',
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un rol con ese nombre.']);
        }

        return redirect()->route('roles.index')->with('status', 'Rol actualizado correctamente.');
    }

    public function destroy(Rol $rol): RedirectResponse
    {
        DB::transaction(function () use ($rol): void {
            Rol::query()->orderBy('id')->lockForUpdate()->get();
            $rol = Rol::query()->lockForUpdate()->findOrFail($rol->getKey());

            if ($rol->usuarios()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'rol' => 'No se puede eliminar un rol que tiene usuarios asignados.',
                ]);
            }

            $rolId = $rol->getKey();
            $nombre = $rol->nombre;

            $rol->permisos()->detach();
            $rol->delete();

            Auditoria::query()->create([
                'user_id' => Auth::id(),
                'accion' => 'ROL_ELIMINADO',
                'entidad' => 'Rol',
                'registro_id' => $rolId,
                'fecha_hora' => now(),
                'resultado' => 'EXITO',
                'descripcion' => 'Rol '.$nombre.' eliminado sin usuarios asignados.',
            ]);
        });

        return redirect()->route('roles.index')->with('status', 'Rol eliminado correctamente.');
    }
}
