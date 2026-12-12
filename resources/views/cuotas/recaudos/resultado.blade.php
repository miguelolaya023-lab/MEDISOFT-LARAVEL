<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Resultado del recaudo de cuota</h2></x-slot>

    <section class="mx-auto max-w-3xl px-4 py-8 sm:px-6" aria-labelledby="pago-resultado">
        <div class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
            @if ($recaudo === null)
                <h3 id="pago-resultado" class="font-semibold">Cuota EXENTA</h3>
                <p>El importe de la cuota es cero. No requiere recaudo.</p>
                @can('liquidarCuotaModeradora')
                    <a class="text-violet-700 underline" href="{{ route('cuotas.liquidaciones.show', $atencion) }}">Ver liquidación</a>
                @endcan
            @else
            <h3 id="pago-resultado" class="text-lg font-semibold text-gray-900">Comprobante {{ $recaudo->numero_comprobante }}</h3>
            <x-input-error :messages="$errors->all()" role="alert" />
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="font-medium text-gray-600">Paciente</dt>
                    <dd>{{ $atencion->cita->paciente->nombres }} {{ $atencion->cita->paciente->apellidos }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-gray-600">Estado de la liquidación #{{ $liquidacion->id }}</dt>
                    <dd>{{ $liquidacion->estadoCuota() }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-gray-600">Fecha de recaudo</dt>
                    <dd>{{ $recaudo->fecha_recaudo->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-gray-600">Método de pago</dt>
                    <dd>{{ $recaudo->metodo_pago }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-gray-600">Valor recaudado</dt>
                    <dd>{{ $recaudo->valor_recaudado }} COP</dd>
                </div>
                <div>
                    <dt class="font-medium text-gray-600">Estado del recaudo</dt>
                    <dd class="font-semibold text-violet-900">{{ $recaudo->estado }}</dd>
                </div>
            </dl>
            <div class="flex flex-wrap gap-4">
                @can('emitirComprobanteCuota')
                    <a href="{{ route('recaudos.comprobantes.buscar', ['numero_comprobante' => $recaudo->numero_comprobante]) }}" class="rounded-sm font-medium text-violet-700 underline hover:text-violet-900 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-700">Ver comprobante</a>
                @endcan
                <a href="{{ route('cuotas.recaudos.index') }}" class="rounded-sm font-medium text-violet-700 underline hover:text-violet-900 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-700">Volver a liquidaciones pendientes</a>
            </div>
            @endif
        </div>
    </section>
</x-app-layout>
