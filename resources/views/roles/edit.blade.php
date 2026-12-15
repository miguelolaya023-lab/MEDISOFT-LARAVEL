<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            Editar rol: {{ $rol->nombre }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-6xl sm:px-6 lg:px-8">
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <form method="POST" action="{{ route('roles.update', $rol) }}">
                    @csrf
                    @method('PUT')
                    @include('roles._form', ['rol' => $rol, 'textoBoton' => 'Actualizar rol'])
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
