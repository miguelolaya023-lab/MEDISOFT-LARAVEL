@php
    $seleccionados = collect(old('permisos', isset($rol) ? $rol->permisos->pluck('id')->all() : []))
        ->map(static fn ($id): int => (int) $id)
        ->all();
@endphp

<div class="space-y-6">
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        <div>
            <x-input-label for="nombre" value="Nombre del rol" />
            <x-text-input
                id="nombre"
                name="nombre"
                type="text"
                class="mt-1 block w-full focus:border-teal-600 focus:ring-teal-600"
                :value="old('nombre', $rol->nombre ?? '')"
                required
                maxlength="100"
                placeholder="Ej. Auxiliar de admisiones"
            />
            <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="descripcion" value="Descripción" />
            <x-text-input
                id="descripcion"
                name="descripcion"
                type="text"
                class="mt-1 block w-full focus:border-teal-600 focus:ring-teal-600"
                :value="old('descripcion', $rol->descripcion ?? '')"
                maxlength="255"
                placeholder="Descripción breve del alcance del rol"
            />
            <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
        </div>
    </div>

    <div class="space-y-3">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-800">Catálogo funcional de permisos</h3>
                <p class="text-xs text-gray-500">Seleccione únicamente permisos existentes del catálogo. Los permisos clínicos requieren además perfil profesional Médico en el usuario.</p>
            </div>
        </div>

        <x-input-error :messages="$errors->get('permisos')" />
        <x-input-error :messages="$errors->get('permisos.*')" />

        @if ($permisos->isEmpty())
            <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                No hay permisos cargados en el catálogo. Ejecute los seeders de seguridad y permisos.
            </p>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($permisos as $permiso)
                    <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 p-3 transition hover:border-teal-400 hover:bg-teal-50/40">
                        <input
                            type="checkbox"
                            name="permisos[]"
                            value="{{ $permiso->id }}"
                            @checked(in_array($permiso->id, $seleccionados, true))
                            class="mt-0.5 rounded border-gray-300 text-teal-700 focus:ring-teal-600"
                        />
                        <span class="text-sm leading-snug">
                            <span class="block font-semibold text-gray-900">{{ $permiso->codigo }}</span>
                            <span class="block text-xs text-gray-600">{{ $permiso->descripcion }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4">
        <a href="{{ route('roles.index') }}" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
            Cancelar
        </a>

        <button type="submit" class="inline-flex items-center rounded-md border border-transparent bg-teal-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition hover:bg-teal-800 focus:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
            {{ $textoBoton }}
        </button>
    </div>
</div>
