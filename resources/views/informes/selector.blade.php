<div class="min-w-0">
    <x-input-label :for="$campo" :value="$etiqueta" />
    <select id="{{ $campo }}" name="{{ $campo }}" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-violet-500 focus:ring-violet-500">
        <option value="">Sin filtro</option>
        @foreach ($opciones as $clave => $texto)
            <option value="{{ $clave }}" @selected((string) ($filtros[$campo] ?? '') === (string) $clave)>{{ $texto }}</option>
        @endforeach
    </select>
</div>
