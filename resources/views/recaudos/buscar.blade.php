<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">{{ $anulacion ? 'Anular recaudo de cuota moderadora' : 'Emitir comprobante de cuota moderadora' }}</h2></x-slot>
    <section class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <form method="GET" action="{{ route($anulacion ? 'recaudos.anulaciones.buscar' : 'recaudos.comprobantes.buscar') }}" class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
            <x-input-error :messages="$errores ?? []" role="alert" />
            <div>
                <x-input-label for="numero_comprobante" value="Número de comprobante" />
                <x-text-input id="numero_comprobante" name="numero_comprobante" class="mt-1 block w-full" maxlength="29" autocomplete="off" spellcheck="false" required />
            </div>
            <x-primary-button>Buscar comprobante</x-primary-button>
        </form>
    </section>
</x-app-layout>
