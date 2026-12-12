<dl class="grid gap-4 text-sm sm:grid-cols-2">
    <div><dt class="font-medium text-gray-600">Paciente</dt><dd>{{ $atencion->cita->paciente->nombres }} {{ $atencion->cita->paciente->apellidos }}</dd></div>
    <div><dt class="font-medium text-gray-600">EPS</dt><dd>{{ $atencion->cita->remision->eps->nombre }}</dd></div>
    <div><dt class="font-medium text-gray-600">Remisión</dt><dd>{{ $atencion->cita->remision->numero_remision }}</dd></div>
    <div><dt class="font-medium text-gray-600">Atención #{{ $atencion->id }}</dt><dd>{{ $atencion->fecha_hora_fin->timezone('America/Bogota')->format('d/m/Y H:i') }}</dd></div>
    @if ($liquidacion)
        <div><dt class="font-medium text-gray-600">Cuota moderadora académica</dt><dd>{{ $liquidacion->valor_total }} COP · {{ $liquidacion->estadoCuota() }}</dd></div>
    @endif
    @if ($tramite)
        <div><dt class="font-medium text-gray-600">Número de trámite</dt><dd class="break-all">{{ $tramite->numero_tramite }}</dd></div>
        <div><dt class="font-medium text-gray-600">Estado actual</dt><dd class="font-semibold text-violet-800">{{ $tramite->estado }}</dd></div>
        @if ($tramite->numero_radicado !== null)
            <div><dt class="font-medium text-gray-600">Radicación simulada</dt><dd>{{ $tramite->numero_radicado }} · {{ $tramite->fecha_radicacion->format('d/m/Y') }}</dd></div>
        @endif
    @endif
</dl>
