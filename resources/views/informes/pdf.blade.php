<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page { margin: 32pt 32pt 48pt; }
        body { font: 9pt "DejaVu Sans", sans-serif; color: #292044; }
        h1 { font-size: 17pt; margin: 8pt 0; }
        .marca { color: #6233a3; font-weight: bold; }
        table { table-layout: fixed; width: 100%; border-collapse: collapse; margin: 12pt 0; }
        th,td { text-align: left; vertical-align: top; padding: 5pt; border-bottom: 1pt solid #ddd9ed; overflow-wrap: break-word; word-wrap: break-word; }
        th { background: #eeeafd; color: #422576; }
        @if (in_array($tipo, ['ingresos', 'recaudos', 'tramites'], true))
            th:first-child { width: 29%; }
            td:first-child { font-size: 8pt; }
        @endif
        tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        p { overflow-wrap: break-word; }
    </style>
</head>
<body>
    <div class="marca">MEDISOFT · Gestión del consultorio</div>
    <h1>{{ $titulo }}</h1>
    <p>Período de {{ $periodo }} · Generado el {{ $generado }} (Bogotá)</p>
    @if ($criterios)<p>{{ implode(' • ', $criterios) }}</p>@endif
    <table>
        <thead><tr>@foreach ($columnas as $columna)<th>{{ $columna }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($filas as $fila)
                <tr>@foreach ($fila as $valor)<td>{{ $valor }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
