<?php

namespace App\Services;

use App\Models\AtencionMedica;
use App\Models\Liquidacion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LiquidarCuotaModeradora
{
    public function __construct(private readonly ContextoAtencionClinica $contexto) {}

    /** @return Builder<AtencionMedica> */
    public static function consultaAtenciones(): Builder
    {
        return AtencionMedica::query()->select('atenciones_medicas.*')
            ->join('citas as cita', 'cita.id', '=', 'atenciones_medicas.cita_id')
            ->join('historias_clinicas as historia', 'historia.id', '=', 'atenciones_medicas.historia_clinica_id')
            ->join('remisiones_eps as remision', 'remision.id', '=', 'cita.remision_id')
            ->whereColumn('cita.medico_id', 'atenciones_medicas.medico_id')
            ->whereColumn('historia.paciente_id', 'cita.paciente_id')
            ->whereColumn('remision.paciente_id', 'cita.paciente_id')
            ->where('cita.modalidad', 'EPS')->where('cita.estado', 'ATENDIDA')
            ->where('atenciones_medicas.estado', 'FINALIZADA')->whereNotNull('atenciones_medicas.fecha_hora_fin')
            ->where('remision.estado', 'USADA');
    }

    public static function exigirAtencion(AtencionMedica $atencion): void
    {
        $cita = $atencion->cita;
        abort_unless($atencion->cita_id === $cita->id && $atencion->medico_id === $cita->medico_id
            && $atencion->historiaClinica->paciente_id === $cita->paciente_id, 404);
        abort_unless($atencion->estado === 'FINALIZADA' && $atencion->fecha_hora_fin !== null
            && $cita->estado === 'ATENDIDA' && $cita->modalidad === 'EPS'
            && $cita->remision?->estado === 'USADA' && $cita->remision->paciente_id === $cita->paciente_id,
            422, 'Se requiere una atención EPS finalizada con cita atendida y remisión correspondiente.');
    }

    public function listar(): LengthAwarePaginator
    {
        return self::consultaAtenciones()
            ->join('pacientes as paciente', 'paciente.id', '=', 'cita.paciente_id')
            ->leftJoin('liquidaciones as liquidacion', 'liquidacion.atencion_medica_id', '=', 'atenciones_medicas.id')
            ->where(fn ($query) => $query->whereNull('liquidacion.id')->orWhere('liquidacion.modalidad', 'EPS'))
            ->select('atenciones_medicas.id', 'cita.fecha', 'paciente.nombres', 'paciente.apellidos', 'liquidacion.id as liquidacion_id')
            ->orderByDesc('cita.fecha')->orderByDesc('atenciones_medicas.id')->paginate(20);
    }

    /** @return array{atencion: AtencionMedica, liquidacion: ?Liquidacion, importe: ?string, version: ?string, errorConfiguracion: ?string} */
    public function consultar(User $actor, AtencionMedica $atencion): array
    {
        self::exigirAtencion($atencion);
        $atencion->load(['cita.paciente:id,nombres,apellidos', 'cita.remision.eps:id,nombre']);
        $liquidacion = Liquidacion::query()->where('atencion_medica_id', $atencion->id)->withExists('recaudoVigente')->first();
        abort_if($liquidacion !== null && $liquidacion->modalidad !== 'EPS', 409, 'La atención tiene una liquidación incompatible.');
        [$importe, $error] = $liquidacion === null ? $this->parametro() : [$liquidacion->valor_total, null];

        return [
            'atencion' => $atencion, 'liquidacion' => $liquidacion, 'importe' => $importe, 'errorConfiguracion' => $error,
            'version' => $liquidacion === null && $importe !== null ? $this->version($actor, $atencion, $importe) : null,
        ];
    }

    public function liquidar(User $actor, AtencionMedica $atencion, string $version): string
    {
        return $this->contexto->escribir($actor, $atencion, 'liquidarCuotaModeradora', function (AtencionMedica $actual, User $responsable) use ($version): string {
            self::exigirAtencion($actual);
            $existente = Liquidacion::query()->where('atencion_medica_id', $actual->id)->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless($existente->modalidad === 'EPS', 409, 'La atención tiene una liquidación incompatible.');

                return (string) $existente->id;
            }
            [$importe, $error] = $this->parametro();
            if ($error !== null || ! hash_equals($this->version($responsable, $actual, $importe), $version)) {
                throw ValidationException::withMessages(['version_importe' => $error ?? 'El importe cambió. Revíselo y confirme de nuevo.']);
            }
            $cuota = Liquidacion::query()->create(['atencion_medica_id' => $actual->id, 'modalidad' => 'EPS',
                'valor_total' => $importe, 'fecha_liquidacion' => now(), 'creado_por' => $responsable->id]);
            throw_unless($cuota->exists, RuntimeException::class, 'No se pudo registrar la cuota.');
            AuditarOperacionFinanciera::registrar($responsable, $cuota, 'CUOTA_MODERADORA_LIQUIDADA', 'Se liquidó la cuota moderadora.');

            return (string) $cuota->id;
        }, bloquearRemision: true);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function parametro(): array
    {
        $valor = config('medisoft.valor_cuota_demo');
        if ($valor === null) {
            return [null, 'Falta configurar el importe académico VALOR_CUOTA_DEMO.'];
        }
        if ((! is_string($valor) && ! is_int($valor))
            || ! preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', (string) $valor, $partes)
            || strlen(ltrim($partes[1], '0')) > 10) {
            return [null, 'El parámetro VALOR_CUOTA_DEMO es inválido. Revise la configuración académica.'];
        }

        return [(ltrim($partes[1], '0') ?: '0').'.'.str_pad($partes[2] ?? '', 2, '0'), null];
    }

    private function version(User $actor, AtencionMedica $atencion, string $importe): string
    {
        return hash_hmac('sha256', json_encode(['RF-038', $actor->id, $atencion->id, $atencion->cita_id, $atencion->cita->remision_id, $importe], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
