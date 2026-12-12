<?php

namespace App\Services;

use App\Models\AtencionMedica;
use App\Models\Liquidacion;
use App\Models\SoporteTramiteEps;
use App\Models\TramiteCobroEps;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarTramiteEps
{
    public function __construct(private readonly ContextoAtencionClinica $contexto, private readonly ArchivosSoporteEps $archivos) {}

    /** @return array{atencion:AtencionMedica, liquidacion:?Liquidacion, tramite:?TramiteCobroEps} */
    public function consultarAtencion(string $id): array
    {
        $atencion = LiquidarCuotaModeradora::consultaAtenciones()->with(['cita.paciente', 'cita.remision.eps'])->findOrFail($id);
        $liquidacion = Liquidacion::query()->where('atencion_medica_id', $id)->withExists('recaudoVigente')->first();
        abort_if($liquidacion !== null && $liquidacion->modalidad !== 'EPS', 409, 'La atención tiene una liquidación de otra modalidad.');
        $tramite = TramiteCobroEps::query()->where('atencion_medica_id', $id)->first();
        abort_if($tramite && ($liquidacion === null || $tramite->eps_id !== $atencion->cita->remision->eps_id), 409);

        return compact('atencion', 'liquidacion', 'tramite');
    }

    public function crear(User $actor, string $id): void
    {
        $atencion = AtencionMedica::query()->with('cita.remision')->findOrFail($id);
        $this->contexto->escribir($actor, $atencion, 'crearTramiteEps', function (AtencionMedica $actual, User $responsable): string {
            LiquidarCuotaModeradora::exigirAtencion($actual);
            $liquidacion = Liquidacion::query()->where('atencion_medica_id', $actual->id)->lockForUpdate()->first();
            if ($liquidacion?->modalidad !== 'EPS') {
                throw ValidationException::withMessages(['atencion' => 'Primero debe liquidar la cuota moderadora de esta atención EPS.']);
            }
            $tramite = TramiteCobroEps::query()->where('atencion_medica_id', $actual->id)->lockForUpdate()->first();
            if ($tramite !== null) {
                abort_unless($tramite->eps_id === $actual->cita->remision->eps_id, 409);

                return (string) $tramite->id;
            }
            $tramite = TramiteCobroEps::query()->create([
                'numero_tramite' => 'TRM-'.strtoupper((string) Str::ulid()),
                'atencion_medica_id' => $actual->id,
                'eps_id' => $actual->cita->remision->eps_id,
                'fecha_creacion' => now(),
                'creado_por' => $responsable->id,
            ]);
            abort_unless($tramite->exists, 503, 'No se pudo crear el trámite.');
            AuditarOperacionFinanciera::registrar($responsable, $tramite, 'TRAMITE_EPS_CREADO', 'Se creó el trámite de cobro académico.');

            return (string) $tramite->id;
        }, bloquearRemision: true);
    }

    public function consultarTramite(string $id): TramiteCobroEps
    {
        $tramite = TramiteCobroEps::query()->findOrFail($id);
        $contexto = $this->consultarAtencion((string) $tramite->atencion_medica_id);
        abort_unless($contexto['liquidacion'] !== null && $contexto['tramite']?->is($tramite), 409);
        $contexto['liquidacion']->setRelation('atencion', $contexto['atencion']);
        $tramite->setRelation('liquidacion', $contexto['liquidacion']);

        return $tramite;
    }

    /** @param array{tipo_soporte:string, observacion?:?string} $datos */
    public function adjuntar(User $actor, string $id, UploadedFile $archivo, array $datos): void
    {
        $metadatos = $this->archivos->inspeccionar($archivo);
        $ruta = (string) Str::uuid();
        $intentoGuardar = false;
        $listoParaCommit = false;
        try {
            $this->escribir($actor, $id, 'adjuntarSoporteEps', function (TramiteCobroEps $tramite, User $usuario) use (
                $archivo, $ruta, $datos, $metadatos, &$intentoGuardar, &$listoParaCommit
            ): void {
                $this->exigirPendiente($tramite);
                $intentoGuardar = true;
                $this->archivos->guardar($archivo, $ruta);
                $soporte = $tramite->soportes()->create($metadatos + [
                    'tipo_soporte' => $datos['tipo_soporte'], 'observacion' => $datos['observacion'] ?? null,
                    'ruta_privada' => $ruta, 'fecha_carga' => now(), 'creado_por' => $usuario->id,
                ]);
                abort_unless($soporte->exists && $this->archivos->integro($soporte), 503, 'No se pudo verificar el soporte privado.');
                AuditarOperacionFinanciera::registrar($usuario, $soporte, 'SOPORTE_EPS_ADJUNTADO', 'Se adjuntó un soporte privado.');
                $listoParaCommit = true;
            });
        } catch (Throwable $error) {
            if ($intentoGuardar && ! $listoParaCommit) {
                $this->archivos->eliminarSinReferencia($ruta);
            } elseif ($listoParaCommit) {
                $this->conciliarCommit($ruta);
            }
            throw $error;
        }
    }

    private function conciliarCommit(string $ruta): void
    {
        // Una lectura bloqueante en el primario espera cualquier commit aún en curso.
        try {
            if (DB::transactionLevel() === 0 && ! DB::connection()->getPdo()->inTransaction()) {
                $referencia = DB::transaction(fn () => SoporteTramiteEps::query()->useWritePdo()
                    ->where('ruta_privada', $ruta)->lockForUpdate()->first(['id']));
                if ($referencia === null) {
                    $this->archivos->eliminarSinReferencia($ruta);
                }

                return;
            }
        } catch (Throwable) {
            // Con resultado desconocido conservamos el archivo para su conciliación posterior.
        }
        logger()->warning('RF-044 requiere conciliar un resultado de commit incierto.');
    }

    public function radicar(User $actor, string $id, string $numero, string $fecha): void
    {
        try {
            $this->escribir($actor, $id, 'radicarTramiteEps', function (TramiteCobroEps $tramite, User $responsable) use ($numero, $fecha): void {
                $this->exigirPendiente($tramite);
                if ($fecha < $tramite->liquidacion->atencion->fecha_hora_fin->timezone('America/Bogota')->toDateString()
                    || $fecha > now('America/Bogota')->toDateString()) {
                    throw ValidationException::withMessages(['fecha_radicacion' => 'La fecha debe estar entre el cierre de la atención y hoy.']);
                }
                if (! $tramite->soportes()->lazyById()->contains(fn (SoporteTramiteEps $soporte): bool => $this->archivos->integro($soporte))) {
                    throw ValidationException::withMessages(['soporte' => 'Adjunte al menos un soporte válido antes de radicar.']);
                }
                abort_unless($tramite->update(['numero_radicado' => $numero, 'fecha_radicacion' => $fecha, 'estado' => 'RADICADO']), 503);
                AuditarOperacionFinanciera::registrar($responsable, $tramite, 'TRAMITE_EPS_RADICADO', 'Se registró una radicación simulada.');
            });
        } catch (UniqueConstraintViolationException $error) {
            if (! TramiteCobroEps::query()->where('eps_id', TramiteCobroEps::query()->whereKey($id)->select('eps_id'))
                ->where('numero_radicado', $numero)->exists()) {
                throw $error;
            }
            throw ValidationException::withMessages(['numero_radicado' => 'Esta EPS ya tiene un trámite con ese radicado.']);
        }
    }

    public function actualizar(User $actor, string $id, string $anterior, string $nuevo, ?string $observacion): void
    {
        $this->escribir($actor, $id, 'actualizarEstadoTramiteEps', function (TramiteCobroEps $tramite, User $responsable) use (
            $anterior, $nuevo, $observacion
        ): void {
            if ($tramite->estado !== $anterior || ! in_array($nuevo, $tramite->estadosSiguientes(), true)) {
                throw ValidationException::withMessages(['nuevo_estado' => 'La transición ya no está disponible para el estado actual.']);
            }
            if ($nuevo === 'RECHAZADO' && blank($observacion)) {
                throw ValidationException::withMessages(['observacion' => 'Escriba el motivo de rechazo.']);
            }
            $decision = $tramite->decisiones()->create([
                'estado_anterior' => $anterior, 'estado_nuevo' => $nuevo, 'observacion' => $observacion,
                'fecha_decision' => now(), 'creado_por' => $responsable->id,
            ]);
            abort_unless($decision->exists && $tramite->update(['estado' => $nuevo]), 503);
            AuditarOperacionFinanciera::registrar($responsable, $tramite, 'TRAMITE_EPS_ESTADO_ACTUALIZADO', "Transición de {$anterior} a {$nuevo}.");
        });
    }

    /** @param Closure(TramiteCobroEps, User):void $accion */
    private function escribir(User $actor, string $id, string $permiso, Closure $accion): void
    {
        DB::transaction(function () use ($actor, $id, $permiso, $accion): void {
            $responsable = User::query()->sharedLock()->findOrFail($actor->id);
            $tramite = TramiteCobroEps::query()->lockForUpdate()->findOrFail($id);
            Gate::forUser($responsable)->authorize($permiso);
            $actual = $this->consultarTramite($id);
            $tramite->setRelation('liquidacion', $actual->liquidacion);
            $accion($tramite, $responsable);
        });
    }

    private function exigirPendiente(TramiteCobroEps $tramite): void
    {
        if ($tramite->estado !== 'PENDIENTE') {
            throw ValidationException::withMessages(['estado' => 'Esta operación requiere un trámite PENDIENTE.']);
        }
    }
}
