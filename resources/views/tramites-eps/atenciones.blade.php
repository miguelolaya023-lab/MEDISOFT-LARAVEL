<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Crear trámite de cobro EPS</h2></x-slot>
    <section class="mx-auto max-w-5xl space-y-4 px-4 py-8 sm:px-6">
        <h3 class="text-lg font-semibold">Seleccione una atención EPS finalizada</h3>
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-gray-50"><tr>
                    @foreach (['Atención', 'Paciente', 'EPS', 'Fecha de cierre', 'Acción'] as $etiqueta)
                        <th scope="col" class="px-4 py-3">{{ $etiqueta }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y">
                    @forelse ($atenciones as $atencion)
                        <tr><td class="px-4 py-3">#{{ $atencion->id }}</td>
                            <td class="px-4 py-3">{{ $atencion->cita->paciente->nombres }} {{ $atencion->cita->paciente->apellidos }}</td>
                            <td class="px-4 py-3">{{ $atencion->cita->remision->eps->nombre }}</td>
                            <td class="px-4 py-3">{{ $atencion->fecha_hora_fin->timezone('America/Bogota')->format('d/m/Y') }}</td>
                            <td class="px-4 py-3"><a class="font-semibold text-violet-800 underline" href="{{ route('tramites-eps.creacion.show', $atencion->id) }}">Revisar atención</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-5">No hay atenciones EPS finalizadas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $atenciones->links() }}
    </section>
</x-app-layout>
