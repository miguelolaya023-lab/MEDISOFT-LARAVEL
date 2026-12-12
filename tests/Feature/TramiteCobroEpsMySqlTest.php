<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\TramiteCobroEps;
use Closure;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparaTramitesEps;
use Tests\Concerns\UsaMysqlSprintCuatro;
use Tests\TestCase;
use Throwable;

class TramiteCobroEpsMySqlTest extends TestCase
{
    use PreparaTramitesEps, UsaMysqlSprintCuatro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comprobarMysqlSprintCuatro();
        $this->assertSame('medisoft_s4_test_tramites', DB::connection()->getDatabaseName());
    }

    public function test_creacion_simultanea_conserva_un_numero_y_una_auditoria(): void
    {
        $actor = $this->actorTramites();
        $cuota = $this->cuotaParaTramite($actor);
        $crear = fn (): int => $this->postJson(route('tramites-eps.creacion.store', $cuota->atencion_medica_id), ['confirmacion' => '1'])->status();
        $this->correrConBloqueo($crear, $crear, 302);
        $tramite = TramiteCobroEps::query()->where('atencion_medica_id', $cuota->atencion_medica_id)->sole();
        $this->assertSame(1, Auditoria::query()->where('accion', 'TRAMITE_EPS_CREADO')->where('registro_id', $tramite->id)->count());
    }

    public static function radicaciones(): array
    {
        return ['mismo trámite' => [false], 'dos trámites de una EPS' => [true]];
    }

    #[DataProvider('radicaciones')]
    public function test_radicaciones_simultaneas_protegen_tramite_y_numero(bool $distintos): void
    {
        $actor = $this->actorTramites();
        $uno = $this->tramiteCreado($actor);
        $otro = $distintos ? $this->tramiteCreado($actor, $uno->liquidacion->atencion->cita->remision->eps) : $uno;
        foreach (array_unique([$uno->id, $otro->id]) as $id) {
            $this->post(route('tramites-eps.soportes.store', $id), $this->datosSoporte())->assertRedirect();
        }
        $radicar = fn ($id): int => $this->postJson(route('tramites-eps.radicaciones.store', $id), $this->datosRadicado())->status();
        $this->correrConBloqueo(fn () => $radicar($uno->id), fn () => $radicar($otro->id), 422);
        $this->assertSame('RADICADO', $uno->fresh()->estado);
        if ($distintos) {
            $this->assertSame('PENDIENTE', $otro->fresh()->estado);
            $this->assertNull($otro->fresh()->numero_radicado);
        }
    }

    public static function archivos(): array
    {
        return ['adjuntar primero' => [true], 'radicar primero' => [false]];
    }

    #[DataProvider('archivos')]
    public function test_carga_y_radicacion_se_serializan_sin_huerfanos(bool $cargaPrimero): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $adjuntar = fn (): int => $this->postJson(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())->status();
        $radicar = fn (): int => $this->postJson(route('tramites-eps.radicaciones.store', $tramite), $this->datosRadicado())->status();
        if ($cargaPrimero) {
            $this->correrConBloqueo($adjuntar, $radicar, 302);
        } else {
            $this->assertSame(302, $adjuntar());
            $this->correrConBloqueo($radicar, $adjuntar, 422);
        }
        $this->assertSame('RADICADO', $tramite->fresh()->estado);
        $this->assertSame([$tramite->soportes()->sole()->ruta_privada], Storage::disk('soportes_eps')->allFiles());
    }

    public function test_dos_decisiones_simultaneas_conservan_solo_la_primera(): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $this->post(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())->assertRedirect();
        $this->postJson(route('tramites-eps.radicaciones.store', $tramite), $this->datosRadicado())->assertRedirect();
        $enviar = fn ($estado): int => $this->postJson(route('tramites-eps.estados.store', $tramite), ['estado_anterior' => 'RADICADO',
            'nuevo_estado' => $estado, 'observacion' => 'Decisión de demostración', 'confirmacion' => '1'])->status();
        $this->correrConBloqueo(fn () => $enviar('ACEPTADO'), fn () => $enviar('RECHAZADO'), 422);
        $this->assertSame('ACEPTADO', $tramite->fresh()->estado);
        $this->assertSame('ACEPTADO', $tramite->decisiones()->sole()->estado_nuevo);
    }

    public function test_fallos_de_auditoria_de_las_cuatro_operaciones_revierten_la_escritura(): void
    {
        $actor = $this->actorTramites();
        $cuota = $this->cuotaParaTramite($actor);
        $tramite = $this->tramiteCreado($actor);
        $sinRadicar = $this->tramiteCreado($actor);
        foreach ([$tramite, $sinRadicar] as $registro) {
            $this->post(route('tramites-eps.soportes.store', $registro), $this->datosSoporte())->assertRedirect();
        }
        $this->postJson(route('tramites-eps.radicaciones.store', $tramite), $this->datosRadicado())->assertRedirect();
        $archivos = Storage::disk('soportes_eps')->allFiles();
        $auditorias = Auditoria::query()->count();
        Auditoria::creating(fn () => DB::select('SELECT campo FROM tabla_qa_inexistente'));
        $this->postJson(route('tramites-eps.creacion.store', $cuota->atencion_medica_id), ['confirmacion' => '1'])->assertServiceUnavailable();
        $this->postJson(route('tramites-eps.soportes.store', $sinRadicar), $this->datosSoporte())->assertServiceUnavailable();
        $this->postJson(route('tramites-eps.radicaciones.store', $sinRadicar), $this->datosRadicado())->assertServiceUnavailable();
        $this->postJson(route('tramites-eps.estados.store', $tramite), ['confirmacion' => '1', 'estado_anterior' => 'RADICADO',
            'nuevo_estado' => 'ACEPTADO'])->assertServiceUnavailable();
        $this->assertDatabaseMissing('tramites_cobro_eps', ['atencion_medica_id' => $cuota->atencion_medica_id]);
        $this->assertSame($archivos, Storage::disk('soportes_eps')->allFiles());
        $this->assertSame(1, $sinRadicar->soportes()->count());
        $this->assertSame('PENDIENTE', $sinRadicar->fresh()->estado);
        $this->assertSame('RADICADO', $tramite->fresh()->estado);
        $this->assertSame(0, $tramite->decisiones()->count());
        $this->assertSame($auditorias, Auditoria::query()->count());
    }

    public static function confirmaciones(): array
    {
        return ['rollback confirmado' => [false], 'respuesta de commit perdida' => [true]];
    }

    #[DataProvider('confirmaciones')]
    public function test_concilia_archivo_segun_resultado_persistido_del_commit(bool $confirmado): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $unaVez = true;
        $evento = $confirmado ? TransactionCommitted::class : TransactionCommitting::class;
        Event::listen($evento, function ($evento) use (&$unaVez, $confirmado): void {
            if ($unaVez) {
                $unaVez = false;
                if (! $confirmado) {
                    $evento->connection->getPdo()->rollBack();
                }
                abort(503, 'Fallo de confirmación controlado.');
            }
        });
        $this->postJson(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())->assertServiceUnavailable();
        $this->assertSame((int) $confirmado, $tramite->soportes()->count());
        $this->assertSame($tramite->soportes()->pluck('ruta_privada')->all(), Storage::disk('soportes_eps')->allFiles());
    }

    /** @param Closure():int $primera
     * @param  Closure():int  $segunda
     */
    private function correrConBloqueo(Closure $primera, Closure $segunda, int $estadoEsperado): void
    {
        DB::disconnect();
        $par = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($par);
        [$padre, $hijo] = $par;
        $pid = pcntl_fork();
        $this->assertGreaterThanOrEqual(0, $pid);
        if ($pid === 0) {
            fclose($padre);
            stream_set_timeout($hijo, 20);
            try {
                if (fgets($hijo) !== "iniciar\n") {
                    exit(1);
                }
                fwrite($hijo, DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
                fwrite($hijo, $segunda()."\n");
                exit(0);
            } catch (Throwable) {
                exit(1);
            }
        }

        fclose($hijo);
        stream_set_timeout($padre, 20);
        try {
            DB::beginTransaction();
            $this->assertSame(302, $primera());
            fwrite($padre, "iniciar\n");
            $conexion = (int) fgets($padre);
            $this->assertGreaterThan(0, $conexion);
            $limite = microtime(true) + 6;
            do {
                $espera = DB::selectOne('SELECT 1 AS bloqueada FROM performance_schema.data_lock_waits espera
                    JOIN performance_schema.threads hilo ON hilo.THREAD_ID = espera.REQUESTING_THREAD_ID
                    WHERE hilo.PROCESSLIST_ID = ?', [$conexion]);
                if ($espera === null) {
                    usleep(20000);
                }
            } while ($espera === null && microtime(true) < $limite);
            $this->assertNotNull($espera, 'MySQL debe observar el bloqueo concurrente.');
            DB::commit();
            $this->assertSame($estadoEsperado."\n", fgets($padre));
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            fclose($padre);
            pcntl_waitpid($pid, $estado);
        }
        $this->assertTrue(pcntl_wifexited($estado));
        $this->assertSame(0, pcntl_wexitstatus($estado));
    }
}
