<section class="space-y-4 rounded-lg bg-white p-5 shadow-sm" aria-label="Resultados">
    <div class="flex flex-wrap items-center gap-4">
        <p>Total de registros <strong class="text-lg text-violet-900">{{ $filas->total() }}</strong></p>
        @if ($total !== null)
            <p>Total vigente <strong class="text-lg text-violet-900">{{ $total }} COP</strong></p>
        @endif
        @if (isset($listado) && !$listado)
            @can('exportarInformes')
                <details class="relative">
                    <summary class="cursor-pointer font-medium text-violet-700 underline">Exportar informe</summary>
                    <div class="mt-3 flex flex-wrap gap-4">
                        @foreach (['csv', 'pdf'] as $formato)
                            <a class="text-violet-700 underline" href="{{ route('informes.'.$tipo.'.exportar', ['formato' => $formato] + $filtros) }}">Descargar {{ strtoupper($formato) }}</a>
                        @endforeach
                    </div>
                </details>
            @endcan
        @endif
    </div>
    @if ($filas->isEmpty())
        <p role="status">No se encontraron resultados en esta página.</p>
    @else
        <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $titulo }}">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-violet-100 bg-violet-50 text-gray-800">
                    <tr>
                        @foreach ($columnas as $columna)
                            <th class="px-3 py-2" scope="col">{{ $columna }}</th>
                        @endforeach
                        @if ($ficha)<th class="px-3 py-2" scope="col">Consulta</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($filas as $fila)
                        <tr>
                            @foreach ($fila as $valor)
                                <td class="min-w-28 px-3 py-3 wrap-anywhere">{{ $valor }}</td>
                            @endforeach
                            @if ($ficha)
                                <td class="px-3 py-3"><a class="text-violet-700 underline" href="{{ route('tramites-eps.consulta', ['numero_tramite' => $fila[0]]) }}">Ver ficha</a></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    {{ $filas->links() }}
</section>
