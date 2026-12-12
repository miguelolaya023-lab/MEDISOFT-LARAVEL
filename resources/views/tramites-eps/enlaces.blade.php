<nav aria-label="Operaciones del trámite" class="flex flex-wrap gap-4 text-sm font-medium text-violet-800">
    @foreach (['soportes' => ['adjuntarSoporteEps', 'Soportes'], 'radicaciones' => ['radicarTramiteEps', 'Radicación simulada'], 'estados' => ['actualizarEstadoTramiteEps', 'Actualizar estado']] as $seccion => [$permiso, $texto])
        @if (($modulo ?? '') !== $seccion)
            @can($permiso)<a class="underline" href="{{ route('tramites-eps.'.$seccion.'.show', $tramite->id) }}">{{ $texto }}</a>@endcan
        @endif
    @endforeach
</nav>
