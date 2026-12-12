<?php

namespace App\Services;

use App\Models\SoporteTramiteEps;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArchivosSoporteEps
{
    public const MAX_BYTES = 10485760;

    /** @return array{nombre_archivo:string, mime_type:string, tamano_bytes:int, sha256:string} */
    public function inspeccionar(UploadedFile $archivo): array
    {
        $nombre = $archivo->getClientOriginalName();
        if (! $archivo->isValid() || $archivo->getClientOriginalPath() !== $nombre
            || ! preg_match('/\A[\pL\pN][\pL\pN ._()-]{0,174}\.(pdf|png|jpe?g)\z/iu', $nombre)
            || str_contains($nombre, '..')) {
            throw ValidationException::withMessages(['archivo' => 'Seleccione un archivo PDF, PNG o JPG con nombre válido.']);
        }

        $tamano = $archivo->getSize();
        if ($tamano === false || $tamano < 1 || $tamano > self::MAX_BYTES) {
            throw ValidationException::withMessages(['archivo' => 'El soporte debe tener contenido y pesar hasta 10 MiB.']);
        }

        $bytes = file_get_contents($archivo->getPathname());
        $mime = $archivo->getMimeType();
        $extension = strtolower($archivo->getClientOriginalExtension());
        $valido = is_string($bytes) && strlen($bytes) === $tamano && match ($mime) {
            'application/pdf' => $extension === 'pdf' && $this->esPdf($bytes),
            'image/png' => $extension === 'png' && $this->esPng($bytes),
            'image/jpeg' => in_array($extension, ['jpg', 'jpeg'], true)
                && str_starts_with($bytes, "\xff\xd8\xff") && str_ends_with($bytes, "\xff\xd9")
                && (@getimagesizefromstring($bytes)[2] ?? null) === IMAGETYPE_JPEG,
            default => false,
        };
        if (! $valido) {
            throw ValidationException::withMessages(['archivo' => 'El contenido del archivo no corresponde al formato indicado.']);
        }

        return ['nombre_archivo' => $nombre, 'mime_type' => $mime, 'tamano_bytes' => $tamano, 'sha256' => hash('sha256', $bytes)];
    }

    private function esPdf(string $bytes): bool
    {
        if (! preg_match('/\A%PDF-(?:1\.[0-9]|2\.0)[\r\n]/', $bytes)
            || ! preg_match('/startxref\s+([0-9]+)\s+%%EOF[\x00\x09\x0a\x0c\x0d\x20]*\z/', $bytes, $fin)) {
            return false;
        }
        $posicion = (int) $fin[1];

        return $posicion > 0 && $posicion < strlen($bytes)
            && preg_match('/\G(?:xref\b|[0-9]+\s+[0-9]+\s+obj\b)/', $bytes, offset: $posicion) === 1;
    }

    private function esPng(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n") || substr($bytes, 12, 4) !== 'IHDR'
            || (@getimagesizefromstring($bytes)[2] ?? null) !== IMAGETYPE_PNG) {
            return false;
        }
        $hayImagen = false;
        $longitud = strlen($bytes);
        for ($posicion = 8; $posicion + 12 <= $longitud;) {
            $tamano = unpack('N', substr($bytes, $posicion, 4))[1];
            if ($tamano > $longitud - $posicion - 12) {
                return false;
            }
            $tipo = substr($bytes, $posicion + 4, 4);
            $contenido = substr($bytes, $posicion + 4, $tamano + 4);
            $posicion += $tamano + 12;
            if (hash('crc32b', $contenido, true) !== substr($bytes, $posicion - 4, 4)) {
                return false;
            }
            $hayImagen = $hayImagen || ($tipo === 'IDAT' && $tamano > 0);
            if ($tipo === 'IEND') {
                return $hayImagen && $tamano === 0 && $posicion === $longitud;
            }
        }

        return false;
    }

    public function guardar(UploadedFile $archivo, string $ruta): void
    {
        try {
            $guardado = Storage::disk('soportes_eps')->putFileAs('', $archivo, $ruta);
        } catch (FilesystemException) {
            abort(503, 'No fue posible guardar el soporte privado.');
        }
        abort_unless($guardado === $ruta, 503, 'No fue posible guardar el soporte privado.');
    }

    public function eliminarSinReferencia(string $ruta): void
    {
        try {
            Storage::disk('soportes_eps')->delete($ruta);
        } catch (FilesystemException) {
            logger()->warning('RF-044 requiere revisión de archivos sin referencia.');
        }
    }

    /** @return resource|null */
    private function abrirVerificado(SoporteTramiteEps $soporte)
    {
        try {
            $stream = Storage::disk('soportes_eps')->readStream($soporte->ruta_privada);
        } catch (FilesystemException) {
            return null;
        }
        if (! is_resource($stream)) {
            return null;
        }

        $hash = hash_init('sha256');
        $tamano = hash_update_stream($hash, $stream, self::MAX_BYTES + 1);
        if ($tamano !== $soporte->tamano_bytes || ! hash_equals($soporte->sha256, hash_final($hash)) || ! rewind($stream)) {
            fclose($stream);

            return null;
        }

        return $stream;
    }

    public function integro(SoporteTramiteEps $soporte): bool
    {
        $stream = $this->abrirVerificado($soporte);
        if ($stream === null) {
            return false;
        }
        fclose($stream);

        return true;
    }

    public function descargar(SoporteTramiteEps $soporte): StreamedResponse
    {
        $stream = $this->abrirVerificado($soporte);
        abort_if($stream === null, 404);

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $soporte->nombre_archivo, [
            'Content-Type' => $soporte->mime_type,
            'Content-Length' => (string) $soporte->tamano_bytes,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
