<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            Crear rol
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-6xl sm:px-6 lg:px-8">
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <form method="POST" action="{{ route('roles.store') }}">
                    @csrf
                    @include('roles._form', ['textoBoton' => 'Guardar rol'])
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
