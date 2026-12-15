<?php

namespace App\Services;

use App\Models\Eps;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class ExportarInforme
{
    public function __construct(private readonly ConsultarInformes $informes) {}

    public function generar(string $tipo, array $filtros, string $formato): Response
    {
        $nombre = 'medisoft-'.$tipo.'-'.$filtros['fecha_inicial'].'-'.$filtros['fecha_final'].'.'.$formato;
        $resultado = DB::transaction(function () use ($tipo, $filtros, $formato) {
            $consulta = $this->informes->consulta($tipo, $filtros);
            $total = $this->informes->total($tipo, $consulta);
            $columnas = ConsultarInformes::COLUMNAS[$tipo];
            $titulo = ConsultarInformes::TITULOS[$tipo];
            $periodo = ConsultarInformes::FECHAS[$tipo].' · '.$filtros['fecha_inicial'].' a '.$filtros['fecha_final'];
            $criterios = [];
            if (isset($filtros['eps_id'])) {
                $eps = Eps::findOrFail($filtros['eps_id'], ['nombre', 'nit']);
                $criterios[] = 'EPS '.$eps->nombre.' · '.$eps->nit;
            }
            if (isset($filtros['estado'])) {
                $criterios[] = 'Estado '.$filtros['estado'];
            }
            if (isset($filtros['tipo_paciente'])) {
                $criterios[] = 'Tipo al agendar '.$filtros['tipo_paciente'];
            }
            $generado = now(PeriodoLocal::ZONA)->format('d/m/Y H:i:s');
            $filas = $consulta->lazy(500)->map(fn (object $fila) => $this->informes->fila($tipo, $fila));
            if ($formato === 'csv') {
                return $this->csv($columnas, $filas, $periodo, $criterios, $total);
            }
            $resumen = 'Total de registros '.$consulta->count();
            if ($total !== null) {
                $resumen .= ' · Total vigente '.$total.' COP';
            }
            $html = view('informes.pdf', compact('tipo', 'columnas', 'titulo', 'generado', 'periodo', 'criterios', 'filas'))->render();

            return [$html, $resumen];
        });
        if ($formato === 'csv') {
            return response()->streamDownload(static function () use ($resultado): void {
                try {
                    fpassthru($resultado);
                } finally {
                    fclose($resultado);
                }
            }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Length' => (string) fstat($resultado)['size']]);
        }
        $opciones = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'chroot' => [resource_path('views/informes')]]);
        $pdf = new Dompdf($opciones);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml($resultado[0], 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(34, 562, $resultado[1], $pdf->getFontMetrics()->getFont('DejaVu Sans', 'bold'), 9);
        $pdf->getCanvas()->page_text(695, 562, 'Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$nombre.'"']);
    }

    /** @return resource */
    private function csv(array $columnas, iterable $filas, string $periodo, array $criterios, ?string $total)
    {
        $archivo = fopen('php://temp/maxmemory:2097152', 'w+b');
        throw_unless($archivo && fwrite($archivo, "\xEF\xBB\xBF") === 3, RuntimeException::class);
        $escribir = static function (array $fila) use ($archivo): void {
            $segura = array_map(static fn (string $texto): string => preg_match('/^[\p{Z}\p{C}]*[=+\-@＝＋－＠]|^[\t\r\n]/u', $texto) ? "'".$texto : $texto, $fila);
            throw_if(fputcsv($archivo, $segura, ';', '"', '', "\r\n") === false, RuntimeException::class);
        };
        $escribir($columnas);
        $cantidad = 0;
        foreach ($filas as $fila) {
            $escribir($fila);
            $cantidad++;
        }
        $escribir(['Total de registros', (string) $cantidad]);
        if ($total !== null) {
            $escribir(['Total vigente (COP)', $total]);
        }
        $escribir(['Período', $periodo]);
        foreach ($criterios as $criterio) {
            $escribir(['Filtro', $criterio]);
        }
        throw_unless(rewind($archivo), RuntimeException::class);

        return $archivo;
    }
}
