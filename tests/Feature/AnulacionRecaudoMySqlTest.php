<?php

namespace Tests\Feature;

use App\Models\Eps;
use App\Models\Paciente;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparaRecaudos;
use Tests\Concerns\UsaMysqlSprintCuatro;
use Tests\TestCase;
use Throwable;

class AnulacionRecaudoMySqlTest extends TestCase
{
    use PreparaRecaudos, UsaMysqlSprintCuatro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comprobarMysqlSprintCuatro();
        $this->assertSame('medisoft_s4_test_consulta', DB::connection()->getDatabaseName());
    }

    public static function segundaOperacion(): array
    {
        return ['segunda anulación' => [false], 'registro con intención anterior a la anulación' => [true]];
    }

    #[DataProvider('segundaOperacion')]
    public function test_solo_una_anulacion_vence_y_ningun_registro_obsoleto_sustituye_al_original(bool $registrar): void
    {
        $actor = $this->actorCon('RF-042', 'RF-039');
        $cuota = $this->cuota($actor, Paciente::factory()->create(), Eps::factory()->create());
        $this->actingAs($actor);
        $intencion = $this->intencionRecaudo($cuota);
        $original = $this->recaudo($cuota);
        $datos = $this->anularDatos($original);
        $anular = route('recaudos.anulaciones.anular');
        $url = $registrar ? route('cuotas.recaudos.store', $cuota) : $anular;
        $this->conSegundaConexion(
            fn (): int => $this->actingAs($actor)->postJson($url, $registrar ? $intencion : $datos)->getStatusCode(),
            function ($canal) use ($anular, $datos, $actor): void {
                DB::beginTransaction();
                try {
                    $this->actingAs($actor)->postJson($anular, $datos)->assertRedirect();
                    $conexion = $this->iniciar($canal);
                    $this->esperarBloqueo($conexion);
                    DB::commit();
                    $this->assertSame("422\n", fgets($canal));
                } finally {
                    if (DB::transactionLevel() > 0) {
                        DB::rollBack();
                    }
                }
            }
        );
        $this->assertSame('ANULADO', $original->fresh()->estado);
        $this->assertSame('PENDIENTE_PAGO', $cuota->estadoCuota());
        $this->assertSame(1, $cuota->recaudos()->count());
        $this->assertSame(1, DB::table('auditorias')->where('accion', 'RECAUDO_CUOTA_ANULADO')->where('registro_id', $original->id)->count());
    }

    public static function consultas(): array
    {
        return ['listado RF-041' => [false], 'historial mixto RF-014' => [true]];
    }

    #[DataProvider('consultas')]
    public function test_total_conteo_y_filas_comparten_instantanea_durante_anulacion_confirmada(bool $historial): void
    {
        $actor = $this->actorCon('RF-042', 'RF-041', 'RF-014');
        $paciente = Paciente::factory()->create();
        $eps = Eps::factory()->create();
        $recaudo = $this->recaudo($this->cuota($actor, $paciente, $eps, '9999999999.99'));
        $this->recaudo($this->cuota($actor, $paciente, $eps, '0.02'));
        $fecha = now('America/Bogota')->toDateString();
        $filtros = ['estado' => 'REGISTRADO', 'fecha_inicial' => $fecha, 'fecha_final' => $fecha];
        $url = $historial ? route('pacientes.historial-pagos.resultados', ['pacienteId' => $paciente] + $filtros)
            : route('recaudos.consultas.index', ['eps_id' => $eps->id] + $filtros);
        $this->conSegundaConexion(
            fn (): int => $this->actingAs($actor)->postJson(route('recaudos.anulaciones.anular'), $this->anularDatos($recaudo))->getStatusCode(),
            function ($canal) use ($url, $actor, $recaudo, $historial): void {
                $confirmada = false;
                DB::listen(function (QueryExecuted $evento) use ($canal, &$confirmada): void {
                    if (! $confirmada && str_contains(strtolower($evento->sql), 'sum(')) {
                        $confirmada = true;
                        $this->iniciar($canal);
                        $this->assertSame("302\n", fgets($canal));
                    }
                });
                $antes = $this->actingAs($actor)->get($url)->assertOk()->assertSee($recaudo->numero_comprobante);
                $this->assertTrue($confirmada);
                $despues = $this->get($url)->assertOk()->assertDontSee($recaudo->numero_comprobante);
                if ($historial) {
                    $antes->assertViewHas('historial', fn ($h) => $h->totalCuotaModeradora === '10000000000.01' && $h->movimientos->total() === 2 && $h->movimientos->count() === 2);
                    $despues->assertViewHas('historial', fn ($h) => $h->totalCuotaModeradora === '0.02' && $h->movimientos->total() === 1);
                } else {
                    $antes->assertViewHas('total', '10000000000.01')->assertViewHas('recaudos', fn ($p) => $p->total() === 2 && $p->count() === 2);
                    $despues->assertViewHas('total', '0.02')->assertViewHas('recaudos', fn ($p) => $p->total() === 1);
                }
            }
        );
    }

    public function test_mysql_revierte_la_anulacion_si_mysql_rechaza_auditoria(): void
    {
        $actor = $this->actorCon('RF-042');
        $recaudo = $this->recaudo($this->cuota($actor, Paciente::factory()->create(), Eps::factory()->create()));
        $antes = $recaudo->getAttributes();
        DB::unprepared("CREATE TRIGGER prueba_rf042_auditoria BEFORE INSERT ON auditorias FOR EACH ROW
            BEGIN IF NEW.accion='RECAUDO_CUOTA_ANULADO' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo QA'; END IF; END");
        try {
            $this->actingAs($actor)->postJson(route('recaudos.anulaciones.anular'), $this->anularDatos($recaudo))->assertStatus(503);
            $this->assertSame($antes, $recaudo->fresh()->getAttributes());
            $this->assertSame(0, DB::table('auditorias')->where('accion', 'RECAUDO_CUOTA_ANULADO')->where('registro_id', $recaudo->id)->count());
        } finally {
            DB::unprepared('DROP TRIGGER prueba_rf042_auditoria');
        }
    }

    private function conSegundaConexion(Closure $operacion, Closure $lector): void
    {
        DB::disconnect();
        $canales = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($canales);
        [$padre, $hijo] = $canales;
        $pid = pcntl_fork();
        $this->assertGreaterThanOrEqual(0, $pid);
        if ($pid === 0) {
            fclose($padre);
            stream_set_timeout($hijo, 20);
            if (fgets($hijo) !== "iniciar\n") {
                exit(1);
            }
            try {
                fwrite($hijo, DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
                fwrite($hijo, (string) $operacion()."\n");
                exit(0);
            } catch (Throwable) {
                exit(1);
            }
        }

        fclose($hijo);
        stream_set_timeout($padre, 20);
        try {
            $lector($padre);
        } finally {
            fclose($padre);
            pcntl_waitpid($pid, $estado);
        }
        $this->assertTrue(pcntl_wifexited($estado));
        $this->assertSame(0, pcntl_wexitstatus($estado));
    }

    /** @param resource $canal */
    private function iniciar($canal): int
    {
        fwrite($canal, "iniciar\n");
        $conexion = (int) fgets($canal);
        $this->assertGreaterThan(0, $conexion);

        return $conexion;
    }

    private function esperarBloqueo(int $conexion): void
    {
        $limite = microtime(true) + 6;
        do {
            $espera = DB::selectOne('SELECT 1 AS bloqueada FROM performance_schema.data_lock_waits espera
                JOIN performance_schema.threads hilo ON hilo.THREAD_ID = espera.REQUESTING_THREAD_ID
                WHERE hilo.PROCESSLIST_ID = ?', [$conexion]);
            if ($espera !== null) {
                return;
            }
            usleep(20000);
        } while (microtime(true) < $limite);

        $this->fail('MySQL no observó la espera entre solicitudes concurrentes.');
    }
}
