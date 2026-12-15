<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Consultar trámite de cobro EPS</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-5 px-4 py-8 sm:px-6">
        <form method="GET" class="space-y-4 rounded-lg bg-white p-5 shadow-sm">
            <p>Indica el número de trámite o el radicado. Si varias EPS comparten el radicado, selecciona una.</p>
            <div class="grid gap-4 lg:grid-cols-3">
                @foreach (['numero_tramite' => 'Número de trámite', 'numero_radicado' => 'Número de radicado'] as $campo => $etiqueta)
                    <div><x-input-label :for="$campo" :value="$etiqueta" />
                        <x-text-input :id="$campo" :name="$campo" :value="$filtros[$campo] ?? ''" class="mt-1 block w-full" />
                    </div>
                @endforeach
                @include('informes.selector', ['campo' => 'eps_id', 'etiqueta' => 'EPS', 'opciones' => $entidades->mapWithKeys(fn ($eps) => [$eps->id => $eps->nombre.' · '.$eps->nit.' · '.$eps->estado])])
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <x-primary-button>Buscar</x-primary-button>
                <a href="{{ route('tramites-eps.consulta') }}" class="text-violet-700 underline">Limpiar filtros</a>
            </div>
        </form>
        @if ($tramite)
            <section class="space-y-5 rounded-lg bg-white p-5 wrap-anywhere shadow-sm">
                @include('tramites-eps.datos', ['liquidacion' => $tramite->liquidacion, 'atencion' => $tramite->liquidacion->atencion])
                <p>Liquidación #{{ $tramite->liquidacion->id }} · Creado el {{ $tramite->fecha_creacion->timezone('America/Bogota')->format('d/m/Y H:i') }}</p>
                <h3 class="font-semibold">Historial de decisiones</h3>
                @forelse ($tramite->decisiones as $decision)
                    <p>{{ $decision->fecha_decision->timezone('America/Bogota')->format('d/m/Y H:i') }} · {{ $decision->estado_anterior }} → {{ $decision->estado_nuevo }}
                        @if ($decision->observacion !== null) · {{ $decision->observacion }} @endif
                    </p>
                @empty
                    <p>Sin decisiones registradas.</p>
                @endforelse
                @can('adjuntarSoporteEps')
                    <h3 class="font-semibold">Soportes privados</h3>
                    @forelse ($tramite->soportes as $soporte)
                        <a class="block text-violet-700 underline" href="{{ route('tramites-eps.soportes.download', [$tramite, $soporte]) }}">Descargar {{ $soporte->nombre_archivo }}</a>
                    @empty
                        <p>Sin soportes.</p>
                    @endforelse
                @endcan
            </section>
        @elseif ($filtros)
            <p role="status">{{ $ambiguo ? 'Radicado compartido. Selecciona la EPS y vuelve a buscar.' : 'No se encontraron trámites.' }}</p>
        @endif
    </div>
</x-app-layout>
