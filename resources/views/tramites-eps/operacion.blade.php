<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">{{ $titulo }}</h2></x-slot>
    <section class="mx-auto max-w-4xl space-y-4 px-4 py-8 sm:px-6">
        @if (session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-4 text-emerald-900">{{ session('status') }}</p>@endif
        <x-input-error :messages="$errors->all()" role="alert" />
        <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <h3 class="text-lg font-semibold">Información del trámite</h3>
            @include('tramites-eps.datos', ['atencion' => $tramite->liquidacion->atencion, 'liquidacion' => $tramite->liquidacion])
        </div>
        <div class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
            @if ($modulo === 'soportes')
                <h3 class="text-lg font-semibold">Archivos del trámite</h3>
                <ul class="divide-y text-sm">
                    @forelse ($tramite->soportes as $soporte)
                        <li class="space-y-1 py-2">
                            <a href="{{ route('tramites-eps.soportes.download', [$tramite->id, $soporte->id]) }}" class="break-all font-medium text-violet-800 underline">Descargar {{ $soporte->nombre_archivo }}</a>
                            <p>{{ \App\Models\SoporteTramiteEps::TIPOS[$soporte->tipo_soporte] }} · {{ $soporte->fecha_carga->timezone('America/Bogota')->format('d/m/Y H:i') }} · {{ $soporte->tamano_bytes }} bytes</p>
                            @if ($soporte->observacion)<p class="break-words">{{ $soporte->observacion }}</p>@endif
                        </li>
                    @empty
                        <li>Este trámite aún no tiene soportes.</li>
                    @endforelse
                </ul>
                @if ($tramite->estado === 'PENDIENTE')
                    <form method="POST" action="{{ route('tramites-eps.soportes.store', $tramite->id) }}" enctype="multipart/form-data" class="space-y-4" x-data="{ enviando: false }" x-on:submit="enviando = true">
                        @csrf
                        <div><x-input-label for="archivo" value="Archivo de soporte" />
                            <input class="mt-1 block w-full" id="archivo" type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required aria-describedby="formatos">
                            <p id="formatos" class="text-sm text-gray-600">PDF, PNG o JPG de hasta 10 MiB.</p></div>
                        <div><x-input-label for="tipo_soporte" value="Tipo de soporte" />
                            <select class="w-full rounded-md border-gray-300" id="tipo_soporte" name="tipo_soporte" required>
                                <option value="">Seleccione el tipo</option>
                                @foreach (\App\Models\SoporteTramiteEps::TIPOS as $valor => $texto)
                                    <option value="{{ $valor }}">{{ $texto }}</option>
                                @endforeach
                            </select></div>
                        <div><x-input-label for="observacion" value="Observación opcional" />
                            <textarea class="w-full rounded-md border-gray-300" id="observacion" name="observacion" maxlength="300"></textarea></div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="confirmacion" value="1" required> Confirmo el archivo y su tipo.</label>
                        <x-primary-button x-bind:disabled="enviando">Adjuntar soporte</x-primary-button>
                    </form>
                @endif
            @elseif ($modulo === 'radicaciones')
                <h3 class="text-lg font-semibold">Radicación simulada</h3>
                <p class="text-sm">El registro queda en MEDISOFT para la demostración académica.</p>
                @if ($tramite->estado === 'PENDIENTE' && $tramite->soportes_count)
                    <form method="POST" action="{{ route('tramites-eps.radicaciones.store', $tramite->id) }}" class="space-y-4" x-data="{ enviando: false }" x-on:submit="enviando = true">
                        @csrf
                        <div><x-input-label for="numero_radicado" value="Número de radicado" />
                            <x-text-input class="w-full" id="numero_radicado" name="numero_radicado" maxlength="100" required /></div>
                        <div><x-input-label for="fecha_radicacion" value="Fecha de radicación" />
                            <x-text-input id="fecha_radicacion" name="fecha_radicacion" type="date" min="{{ $tramite->liquidacion->atencion->fecha_hora_fin->timezone('America/Bogota')->toDateString() }}" max="{{ now('America/Bogota')->toDateString() }}" required /></div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="confirmacion" value="1" required> Confirmo los datos de la radicación simulada.</label>
                        <x-primary-button x-bind:disabled="enviando">Registrar radicación</x-primary-button>
                    </form>
                @elseif ($tramite->estado === 'PENDIENTE')
                    <p>Adjunte al menos un soporte antes de registrar la radicación.</p>
                @else
                    <p>La radicación ya fue registrada.</p>
                @endif
            @else
                <h3 class="text-lg font-semibold">Seguimiento del estado</h3>
                @if ($tramite->decisiones->isNotEmpty())
                    <ol class="divide-y text-sm">
                        @foreach ($tramite->decisiones as $decision)
                            <li class="space-y-1 py-2">{{ $decision->fecha_decision->timezone('America/Bogota')->format('d/m/Y H:i') }} · {{ $decision->estado_anterior }} → {{ $decision->estado_nuevo }}
                                @if ($decision->observacion)<p class="break-words">{{ $decision->observacion }}</p>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($tramite->estadosSiguientes())
                    <form method="POST" action="{{ route('tramites-eps.estados.store', $tramite->id) }}" class="space-y-4" x-data="{ enviando: false, estado: '' }" x-on:submit="enviando = true">
                        @csrf
                        <input type="hidden" name="estado_anterior" value="{{ $tramite->estado }}">
                        <div><x-input-label for="nuevo_estado" value="Nuevo estado" />
                            <select class="w-full rounded-md border-gray-300" id="nuevo_estado" name="nuevo_estado" x-model="estado" required>
                                <option value="">Seleccione el estado</option>
                                @foreach ($tramite->estadosSiguientes() as $estado)<option>{{ $estado }}</option>@endforeach
                            </select></div>
                        <div><x-input-label for="observacion" value="Observación o motivo de rechazo" />
                            <textarea class="w-full rounded-md border-gray-300" id="observacion" name="observacion" maxlength="1000" x-bind:required="estado === 'RECHAZADO'"></textarea>
                            <p class="text-sm text-gray-600">El motivo es obligatorio al rechazar.</p></div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="confirmacion" value="1" required> Confirmo el cambio de estado.</label>
                        <x-primary-button x-bind:disabled="enviando">Guardar cambio</x-primary-button>
                    </form>
                @elseif ($tramite->estado === 'PENDIENTE')
                    <p>Registre la radicación simulada para iniciar el seguimiento.</p>
                @else
                    <p>El seguimiento administrativo está cerrado.</p>
                @endif
            @endif
            @include('tramites-eps.enlaces')
            <a class="inline-block text-sm text-violet-800 underline" href="{{ route('tramites-eps.'.$modulo.'.index') }}">Buscar otro trámite</a>
        </div>
    </section>
</x-app-layout>
