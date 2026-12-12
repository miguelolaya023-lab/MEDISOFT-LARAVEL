<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Crear trámite de cobro EPS</h2></x-slot>
    <section class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <div class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
            <h3 class="text-lg font-semibold">{{ $tramite ? 'Trámite existente' : 'Revisar atención y cuota' }}</h3>
            <x-input-error :messages="$errors->all()" role="alert" />
            @include('tramites-eps.datos')
            @if ($tramite)
                @include('tramites-eps.enlaces')
            @elseif ($liquidacion)
                <form method="POST" action="{{ route('tramites-eps.creacion.store', $atencion->id) }}" class="space-y-4" x-data="{ enviando: false }" x-on:submit="enviando = true">
                    @csrf
                    <label class="flex items-center gap-2"><input type="checkbox" name="confirmacion" value="1" required> Confirmo la creación del trámite en estado PENDIENTE.</label>
                    <x-primary-button x-bind:disabled="enviando">Crear trámite</x-primary-button>
                </form>
            @else
                <p role="status">Primero debe liquidar la cuota moderadora de esta atención.</p>
            @endif
            <a class="inline-block text-sm text-violet-800 underline" href="{{ route('tramites-eps.creacion.index') }}">Volver a atenciones</a>
        </div>
    </section>
</x-app-layout>
