<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Administrar roles
            </h2>

            @can('create', \App\Models\Rol::class)
                <a href="{{ route('roles.create') }}" class="inline-flex items-center justify-center rounded-md border border-transparent bg-teal-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-teal-800 focus:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
                    Crear rol
                </a>
            @endcan
        </div>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @if (session('status'))
                <div role="status" class="rounded-md border border-teal-200 bg-teal-50 px-4 py-3 text-sm font-medium text-teal-800">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Rol</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Descripción</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Permisos</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Usuarios asignados</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @forelse ($roles as $rol)
                                <tr>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">
                                        {{ $rol->nombre }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        {{ $rol->descripcion ?? 'Sin descripción' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600">
                                        <span class="inline-flex rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-semibold text-teal-800">
                                            {{ $rol->permisos_count }} {{ $rol->permisos_count === 1 ? 'permiso' : 'permisos' }}
                                        </span>
                                        @if ($rol->permisos->isNotEmpty())
                                            <p class="mt-1 text-xs text-gray-500">
                                                {{ $rol->permisos->take(6)->pluck('codigo')->implode(', ') }}@if ($rol->permisos_count > 6) y {{ $rol->permisos_count - 6 }} más @endif
                                            </p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">
                                        {{ $rol->usuarios_count }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                        <div class="flex items-center justify-end gap-4">
                                            @can('update', $rol)
                                                <a href="{{ route('roles.edit', $rol) }}" class="text-teal-700 underline hover:text-teal-900">Editar</a>
                                            @endcan

                                            @can('delete', $rol)
                                                @if ($rol->usuarios_count === 0)
                                                    <form method="POST" action="{{ route('roles.destroy', $rol) }}" onsubmit="return window.confirm('¿Está seguro de eliminar el rol {{ addslashes($rol->nombre) }}?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-red-700 underline hover:text-red-900">
                                                            Eliminar
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-xs text-gray-400" title="No se puede eliminar un rol con usuarios asignados">En uso</span>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">
                                        No hay roles registrados.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
