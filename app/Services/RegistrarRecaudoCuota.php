<?php

namespace App\Services;

use App\Models\AtencionMedica;
use App\Models\Liquidacion;
use App\Models\RecaudoCuotaModeradora;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RegistrarRecaudoCuota
{
    public function __construct(private readonly ContextoAtencionClinica $contexto) {}

    public function listar(): LengthAwarePaginator
    {
        return LiquidarCuotaModeradora::consultaAtenciones()
            ->join('liquidaciones as cuota', 'cuota.atencion_medica_id', '=', 'atenciones_medicas.id')
            ->join('pacientes as paciente', 'paciente.id', '=', 'cita.paciente_id')
            ->leftJoin('recaudos_cuota_moderadora as recaudo', 'recaudo.liquidacion_vigente_id', '=', 'cuota.id')
            ->where('cuota.modalidad', 'EPS')->where('cuota.valor_total', '>', '0.00')->whereNull('recaudo.id')
            ->select('cuota.id', 'cuota.valor_total', 'paciente.nombres', 'paciente.apellidos')
            ->orderByDesc('cuota.id')->paginate(20);
    }

    public function consultar(Liquidacion $liquidacion): AtencionMedica
    {
        abort_unless($liquidacion->modalidad === 'EPS', 422, 'La liquidación no corresponde a una cuota moderadora.');
        $atencion = $liquidacion->atencion;
        LiquidarCuotaModeradora::exigirAtencion($atencion);
        $atencion->load(['cita.paciente:id,nombres,apellidos', 'cita.remision.eps:id,nombre']);

        return $atencion;
    }

    public function firmarIntencion(User $actor, Liquidacion $cuota, string $clave, ?RecaudoCuotaModeradora $ultimo): string
    {
        $generacion = $ultimo === null ? '0-SIN_RECAUDO' : $ultimo->id.'-'.$ultimo->estado;

        return $this->firma($actor, $cuota, $clave, $generacion);
    }

    private function firma(User $actor, Liquidacion $cuota, string $clave, string $generacion): string
    {
        $contenido = ['RF-039', $actor->id, $cuota->id, $clave, $generacion];

        return $generacion.'.'.hash_hmac('sha256', json_encode($contenido, JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @param array{valor_recaudado: string, fecha_recaudo: string, metodo_pago: string, observacion?: ?string, clave_envio: string, intencion: string} $datos */
    public function registrar(User $actor, Liquidacion $liquidacion, array $datos): string
    {
        return $this->contexto->escribir($actor, $liquidacion->atencion, 'registrarRecaudo', function (AtencionMedica $actual, User $responsable) use ($liquidacion, $datos): string {
            LiquidarCuotaModeradora::exigirAtencion($actual);
            $cuota = Liquidacion::query()->where('atencion_medica_id', $actual->id)->lockForUpdate()->findOrFail($liquidacion->id);
            abort_unless($cuota->modalidad === 'EPS' && $cuota->valor_total !== '0.00', 422, 'Solo una cuota EPS positiva admite recaudos.');
            [$entera, $decimal] = array_pad(explode('.', $datos['valor_recaudado'], 2), 2, '');
            if ($cuota->valor_total !== $entera.'.'.str_pad($decimal, 2, '0')) {
                throw ValidationException::withMessages(['valor_recaudado' => 'El valor debe coincidir exactamente con la cuota.']);
            }
            $clave = strtolower($datos['clave_envio']);
            $intencion = $datos['intencion'];
            $generacion = explode('.', $intencion, 2)[0];
            if (! hash_equals($this->firma($responsable, $cuota, $clave, $generacion), $intencion)) {
                throw ValidationException::withMessages(['intencion' => 'La confirmación es inválida. Abra un formulario nuevo.']);
            }
            $huella = hash_hmac('sha256', json_encode([$responsable->id, $cuota->id, $cuota->valor_total, $datos['fecha_recaudo'],
                $datos['metodo_pago'], $datos['observacion'] ?? null], JSON_THROW_ON_ERROR), config('app.key'));
            $anterior = $cuota->recaudos()->where('clave_envio', $clave)->lockForUpdate()->first();
            if ($anterior !== null) {
                if (! hash_equals($anterior->huella_envio, $huella)) {
                    throw ValidationException::withMessages(['clave_envio' => 'Esta confirmación ya se utilizó con otros datos.']);
                }

                return (string) $anterior->id;
            }
            $fecha = now();
            if ($datos['fecha_recaudo'] < $actual->fecha_hora_fin->copy()->timezone('America/Bogota')->toDateString()
                || $datos['fecha_recaudo'] > $fecha->copy()->timezone('America/Bogota')->toDateString()) {
                throw ValidationException::withMessages(['fecha_recaudo' => 'La fecha debe estar entre la finalización local de la atención y hoy.']);
            }
            $vigente = $cuota->recaudoVigente()->lockForUpdate()->first();
            $ultimo = $cuota->recaudos()
                ->when($vigente !== null, fn ($historial) => $historial->where('id', '<', $vigente->id))
                ->orderByDesc('id')->lockForUpdate()->first(['id', 'estado']);
            if (! hash_equals($this->firmarIntencion($responsable, $cuota, $clave, $ultimo), $intencion)) {
                throw ValidationException::withMessages(['intencion' => 'El historial de recaudos cambió. Abra el formulario y confirme nuevamente.']);
            }

            if ($vigente !== null) {
                return (string) $vigente->id;
            }

            $recaudo = $cuota->recaudos()->create([
                'numero_comprobante' => 'CM-'.Str::ulid(), 'valor_recaudado' => $cuota->valor_total,
                'fecha_recaudo' => $datos['fecha_recaudo'], 'fecha_registro' => $fecha, 'metodo_pago' => $datos['metodo_pago'],
                'observacion' => $datos['observacion'] ?? null, 'estado' => 'REGISTRADO', 'creado_por' => $responsable->id,
                'clave_envio' => $clave, 'huella_envio' => $huella,
            ]);
            throw_unless($recaudo->exists, RuntimeException::class, 'No se pudo registrar el recaudo.');
            AuditarOperacionFinanciera::registrar($responsable, $recaudo, 'RECAUDO_REGISTRADO', 'Se registró el recaudo de cuota moderadora.');

            return (string) $recaudo->id;
        }, bloquearRemision: true);
    }
}
