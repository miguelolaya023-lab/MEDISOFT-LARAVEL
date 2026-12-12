<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Anular pago particular</h2></x-slot>
    <section class="mx-auto max-w-3xl px-4 py-8 sm:px-6">
        <div class="space-y-6 rounded-lg bg-white p-6 shadow-sm">
            <form method="GET" action="{{ route('pagos-particulares.anulaciones.buscar') }}" class="space-y-3">
                <x-input-label for="numero_recibo" value="Número de recibo particular" />
                <x-text-input id="numero_recibo" name="numero_recibo" class="block w-full" maxlength="29" :value="$pago->numero_recibo ?? ''" required />
                <x-primary-button>Buscar recibo</x-primary-button>
            </form>
            <x-input-error :messages="$errors->all()" role="alert" />
            @isset($error)<p role="alert">{{ $error }}</p>@endisset
            @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
            @isset($pago)
                <h3 class="font-semibold">Recibo {{ $pago->numero_recibo }}</h3>
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt>Paciente</dt><dd>{{ $pago->liquidacion->atencion->cita->paciente->nombres }} {{ $pago->liquidacion->atencion->cita->paciente->apellidos }}</dd></div>
                    <div><dt>Fecha de pago</dt><dd>{{ $pago->fecha_pago->format('d/m/Y') }}</dd></div>
                    <div><dt>Importe</dt><dd>{{ $pago->valor_pagado }} COP</dd></div>
                    <div><dt>Método</dt><dd>{{ $pago->metodo_pago }}</dd></div>
                    <div><dt>Estado del pago</dt><dd class="font-semibold">{{ $pago->estado }}</dd></div>
                    <div><dt>Estado de la liquidación</dt><dd>{{ $pago->liquidacion->estadoParticular() }}</dd></div>
                </dl>
                @if ($pago->estado === 'REGISTRADO')
                    <form method="POST" action="{{ route('pagos-particulares.anulaciones.store') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="numero_recibo" value="{{ $pago->numero_recibo }}">
                        <x-input-label for="motivo_anulacion" value="Motivo de anulación" />
                        <textarea id="motivo_anulacion" name="motivo_anulacion" class="block w-full rounded-md border-gray-300" rows="3" maxlength="1000" required></textarea>
                        <p class="text-sm text-gray-600">El recibo quedará en el historial y la liquidación volverá a estar pendiente de pago.</p>
                        <div class="flex flex-wrap items-center gap-4">
                            <x-danger-button name="confirmacion" value="1">Confirmar anulación</x-danger-button>
                            <a class="text-violet-700 underline" href="{{ route('pagos-particulares.anulaciones.index') }}">Cancelar</a>
                        </div>
                    </form>
                @endif
            @endisset
        </div>
    </section>
</x-app-layout>
