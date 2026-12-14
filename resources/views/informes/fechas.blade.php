@foreach (['fecha_inicial' => 'Fecha inicial', 'fecha_final' => 'Fecha final'] as $campo => $etiqueta)
    <div class="min-w-0">
        <x-input-label :for="$campo" :value="$etiqueta" />
        <x-text-input type="date" :id="$campo" :name="$campo" :value="$filtros[$campo] ?? ''" :required="$obligatorio" class="mt-1 block w-full" />
    </div>
@endforeach
