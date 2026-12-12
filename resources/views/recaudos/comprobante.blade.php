<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Comprobante de cuota moderadora</h2></x-slot>
    <article class="med-comprobante mx-auto my-8 max-w-3xl rounded-xl border border-violet-100 bg-white p-6 shadow-sm sm:p-10" aria-labelledby="titulo-comprobante">
        <header class="border-b border-violet-100 pb-5">
            <p class="text-sm font-semibold text-violet-800">MEDISOFT</p>
            <h3 id="titulo-comprobante" class="mt-2 text-2xl font-semibold text-slate-900">Comprobante de cuota moderadora</h3>
            <p class="mt-2 break-all text-sm text-slate-700">{{ $recaudo->numero_comprobante }}</p>
        </header>
        @if ($recaudo->estado === 'ANULADO')
            <p class="mt-5 rounded-md border border-red-600 p-3 font-semibold text-red-800">ANULADO <span class="font-normal">· Recaudo histórico sin vigencia</span></p>
        @endif
        @include('recaudos.detalle', ['recaudo' => $recaudo])
        <div class="med-comprobante-acciones flex flex-wrap items-center gap-4 border-t border-violet-100 pt-5" x-data>
            <x-primary-button type="button" @click="window.print()">Imprimir / Guardar como PDF</x-primary-button>
            <a href="{{ route('recaudos.comprobantes.index') }}" class="font-medium text-violet-700 underline">Buscar otro comprobante</a>
        </div>
    </article>
</x-app-layout>
