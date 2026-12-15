<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Revisa los filtros</h2></x-slot>
    <section class="mx-auto my-8 max-w-xl space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <x-input-error :messages="$errores" role="alert" />
        <a class="text-violet-700 underline" href="{{ route($ruta) }}">Volver a la consulta</a>
    </section>
</x-app-layout>
