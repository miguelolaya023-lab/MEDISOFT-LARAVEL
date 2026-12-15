<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">{{ $titulo }}</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 sm:px-6">
        <form method="GET" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">Período de {{ $fecha }} en Bogotá. {{ $listado ? 'Si filtras por fecha, indica ambas.' : 'Ambas fechas son obligatorias.' }}</p>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @include('informes.fechas', ['obligatorio' => !$listado])
                @foreach ($selectores as $campo => [$etiqueta, $opciones])
                    @include('informes.selector')
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <x-primary-button>{{ $listado ? 'Consultar' : 'Generar' }}</x-primary-button>
                <a class="text-violet-700 underline" href="{{ url()->current() }}">Limpiar filtros</a>
            </div>
        </form>
        @if ($filas !== null)
            @include('informes.resultados', ['ficha' => $listado && Gate::allows('consultarTramiteEps')])
        @endif
    </div>
</x-app-layout>
