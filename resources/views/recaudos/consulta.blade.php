<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Consultar recaudos de cuota moderadora</h2></x-slot>

    <div class="mx-auto max-w-6xl space-y-5 px-4 py-8 sm:px-6">
        <form method="GET" action="{{ route('recaudos.consultas.index') }}" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
            <x-input-error :messages="$errores ?? []" role="alert" />
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <x-input-label for="fecha_inicial" value="Fecha inicial" />
                    <x-text-input type="date" id="fecha_inicial" name="fecha_inicial" :value="$filtros['fecha_inicial'] ?? ''" class="mt-1 block w-full" />
                </div>
                <div>
                    <x-input-label for="fecha_final" value="Fecha final" />
                    <x-text-input type="date" id="fecha_final" name="fecha_final" :value="$filtros['fecha_final'] ?? ''" class="mt-1 block w-full" />
                </div>
                <div>
                    <x-input-label for="eps_id" value="EPS" />
                    <select id="eps_id" name="eps_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Todas</option>
                        @foreach ($entidades as $eps)
                            <option value="{{ $eps->id }}" @selected((string) ($filtros['eps_id'] ?? '') === (string) $eps->id)>{{ $eps->nombre }} · {{ $eps->nit }}{{ $eps->estado === 'INACTIVA' ? ' (inactiva)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="estado" value="Estado" />
                    <select id="estado" name="estado" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-violet-500 focus:ring-violet-500">
                        <option value="">Todos</option>
                        <option value="REGISTRADO" @selected(($filtros['estado'] ?? '') === 'REGISTRADO')>Registrado</option>
                        <option value="ANULADO" @selected(($filtros['estado'] ?? '') === 'ANULADO')>Anulado</option>
                    </select>
                </div>
            </div>
            <p class="text-sm text-gray-600">Si filtras por fecha de recaudo, indica las dos fechas.</p>
            <div class="flex flex-wrap items-center gap-4">
                <x-primary-button>Consultar</x-primary-button>
                <a href="{{ route('recaudos.consultas.index') }}" class="font-medium text-violet-700 underline">Limpiar filtros</a>
            </div>
        </form>

        @if ($recaudos !== null)
            <section class="space-y-4 rounded-lg bg-white p-5 shadow-sm" aria-label="Resultados de recaudos de cuota moderadora">
                <p class="text-sm text-gray-700">Total vigente <strong class="ml-1 text-lg text-violet-900">{{ $total }} COP</strong></p>
                @if ($recaudos->isEmpty())
                    <p class="text-sm text-gray-600">No se encontraron recaudos en esta página para los filtros seleccionados.</p>
                @else
                    @php($verComprobante = Gate::allows('emitirComprobanteCuota'))
                    <div class="relative overflow-x-auto" tabindex="0" role="region" aria-label="Tabla de recaudos de cuota moderadora">
                        <table class="w-full text-left text-sm">
                            <caption class="sr-only">Pagos particulares</caption>
                            <thead class="border-b border-violet-100 bg-violet-50 text-gray-800">
                                <tr>
                                    <th scope="col" class="px-3 py-2">Comprobante</th>
                                    <th scope="col" class="px-3 py-2">Paciente</th>
                                    <th scope="col" class="px-3 py-2">Fecha de recaudo</th>
                                    <th scope="col" class="px-3 py-2">EPS</th>
                                    <th scope="col" class="px-3 py-2">Valor</th>
                                    <th scope="col" class="px-3 py-2">Estado</th>
                                    @if ($verComprobante)
                                        <th scope="col" class="px-3 py-2">Comprobante</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($recaudos as $recaudo)
                                    <tr>
                                        <th scope="row" class="whitespace-nowrap px-3 py-3 font-medium">{{ $recaudo->numero_comprobante }}</th>
                                        <td class="px-3 py-3">{{ $recaudo->nombres }} {{ $recaudo->apellidos }}</td>
                                        <td class="whitespace-nowrap px-3 py-3">{{ $recaudo->fecha_recaudo->format('d/m/Y') }}</td>
                                        <td class="px-3 py-3">{{ $recaudo->eps_nombre }}</td>
                                        <td class="whitespace-nowrap px-3 py-3">{{ $recaudo->valor_recaudado }} COP</td>
                                        <td class="px-3 py-3 font-semibold {{ $recaudo->estado === 'ANULADO' ? 'text-red-800' : 'text-emerald-800' }}">{{ $recaudo->estado }}</td>
                                        @if ($verComprobante)
                                            <td class="px-3 py-3">
                                                <a href="{{ route('recaudos.comprobantes.buscar', ['numero_comprobante' => $recaudo->numero_comprobante]) }}" class="font-medium text-violet-700 underline">
                                                    Ver comprobante<span class="sr-only"> {{ $recaudo->numero_comprobante }}</span>
                                                </a>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                {{ $recaudos->links() }}
            </section>
        @endif
    </div>
</x-app-layout>
