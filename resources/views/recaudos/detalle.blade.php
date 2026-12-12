<dl class="grid gap-5 py-6 sm:grid-cols-2">
    <div><dt class="text-sm font-medium text-slate-600">Paciente</dt><dd>{{ $recaudo->nombres }} {{ $recaudo->apellidos }}</dd></div>
    <div><dt class="text-sm font-medium text-slate-600">EPS</dt><dd>{{ $recaudo->eps_nombre }}</dd></div>
    <div><dt class="text-sm font-medium text-slate-600">Fecha de recaudo</dt><dd>{{ $recaudo->fecha_recaudo->format('d/m/Y') }}</dd></div>
    <div><dt class="text-sm font-medium text-slate-600">Método de pago</dt><dd>{{ $recaudo->metodo_pago }}</dd></div>
    <div><dt class="text-sm font-medium text-slate-600">Estado</dt><dd>{{ $recaudo->estado }}</dd></div>
    <div><dt class="text-sm font-medium text-slate-600">Valor recaudado</dt><dd class="text-lg font-semibold">{{ $recaudo->valor_recaudado }} COP</dd></div>
</dl>
