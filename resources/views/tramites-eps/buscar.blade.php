<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">{{ $titulo }}</h2></x-slot>
    <section class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <form method="GET" action="{{ route('tramites-eps.'.$modulo.'.index') }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <x-input-label for="numero_tramite" value="Número de trámite" />
            <x-text-input id="numero_tramite" name="numero_tramite" class="block w-full" required maxlength="30" placeholder="TRM-…" />
            @if ($error)<p role="alert" class="text-sm text-red-700">{{ $error }}</p>@endif
            <x-primary-button>Buscar trámite</x-primary-button>
        </form>
    </section>
</x-app-layout>
