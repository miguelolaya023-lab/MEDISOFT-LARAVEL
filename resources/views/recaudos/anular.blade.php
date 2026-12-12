<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Anular recaudo de cuota moderadora</h2></x-slot>
    <section class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <div class="rounded-xl bg-white p-6 shadow-sm">
            <h3 class="break-all text-lg font-semibold">{{ $recaudo->numero_comprobante }}</h3>
            @include('recaudos.detalle', ['recaudo' => $recaudo])
            @if ($recaudo->estado === 'REGISTRADO')
                <form method="POST" action="{{ route('recaudos.anulaciones.anular') }}" class="space-y-4 border-t pt-5" x-data="{ enviando: false }" @submit="enviando = true">
                    @csrf
                    <input type="hidden" name="numero_comprobante" value="{{ $recaudo->numero_comprobante }}">
                    <div>
                        <x-input-label for="motivo_anulacion" value="Motivo de anulación" />
                        <textarea id="motivo_anulacion" name="motivo_anulacion" maxlength="500" class="mt-1 block w-full rounded-md border-gray-300" required></textarea>
                    </div>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmacion" value="1" class="rounded border-gray-300" required> Confirmo la anulación de este recaudo. La cuota volverá a quedar pendiente de pago.</label>
                    <div class="flex flex-wrap items-center gap-4">
                        <x-danger-button type="submit" x-bind:disabled="enviando">Confirmar anulación</x-danger-button>
                        <a href="{{ route('recaudos.anulaciones.index') }}" class="font-medium text-violet-700 underline">Cancelar</a>
                    </div>
                </form>
            @else
                <p class="mb-4 font-semibold text-red-800" role="status">Este recaudo está anulado.</p>
                <a href="{{ route('recaudos.anulaciones.index') }}" class="font-medium text-violet-700 underline">Buscar otro comprobante</a>
            @endif
        </div>
    </section>
</x-app-layout>
