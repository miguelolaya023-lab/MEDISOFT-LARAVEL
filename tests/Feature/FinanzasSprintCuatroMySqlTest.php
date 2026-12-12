<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Liquidacion;
use App\Models\PagoParticular;
use App\Models\RecaudoCuotaModeradora;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EscenariosFinancierosSprintCuatro;
use Tests\Concerns\UsaMysqlSprintCuatro;
use Tests\TestCase;
use Throwable;

class FinanzasSprintCuatroMySqlTest extends TestCase
{
    use EscenariosFinancierosSprintCuatro;
    use UsaMysqlSprintCuatro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comprobarMysqlSprintCuatro();
    }

    public static function carrerasParticulares(): array
    {
        return [
            'dos anulaciones del mismo recibo' => [true],
            'anulación frente a intento de sustitución obsoleto' => [false],
        ];
    }

    #[DataProvider('carrerasParticulares')]
    public function test_ca037_anulacion_concurrente_y_anulacion_frente_a_registro(bool $doble): void
    {
        $actor = $this->actorFinanciero();
        $liquidacion = $this->liquidacionParticular($actor);
        $registro = route('pagos-particulares.pagos.store', $liquidacion);
        $obsoleta = $this->intencionMovimiento($liquidacion, false);
        $this->postJson($registro, $this->intencionMovimiento($liquidacion, false))->assertRedirect();
        $pago = $liquidacion->pagoVigente()->sole();
        $anulacion = route('pagos-particulares.anulaciones.store');
        $datos = ['numero_recibo' => $pago->numero_recibo, 'motivo_anulacion' => 'Corrección ficticia en carrera.', 'confirmacion' => '1'];
        [$estado, $errores] = $this->competir($anulacion, $datos, $doble ? $anulacion : $registro, $doble ? $datos : $obsoleta, 'citas');
        $this->assertSame(422, $estado);
        $this->assertContains($doble ? 'estado' : 'intencion', $errores);
        $this->assertSame('ANULADO', $pago->fresh()->estado);
        $this->assertSame(1, $liquidacion->pagosParticulares()->count());
        $this->assertSame(1, Auditoria::query()->where('accion', 'PAGO_PARTICULAR_ANULADO')->where('registro_id', $pago->id)->count());
    }

    public function test_ca038_dos_liquidaciones_sobre_la_misma_atencion_crean_una_cuota(): void
    {
        $this->actorFinanciero();
        $atencion = $this->atencionFinanciera();
        $datos = $this->confirmacionCuota($atencion);
        $url = route('cuotas.liquidaciones.store', $atencion);
        [$estado] = $this->competir($url, $datos, $url, $datos, 'remisiones_eps');
        $this->assertSame(302, $estado);
        $cuota = Liquidacion::query()->where('atencion_medica_id', $atencion->id)->sole();
        $this->assertSame('10000.00', $cuota->valor_total);
        $this->assertSame(1, Auditoria::query()->where('accion', 'CUOTA_MODERADORA_LIQUIDADA')->where('registro_id', $cuota->id)->count());
    }

    public function test_ca039_doble_recaudo_comparte_resultado_y_un_solo_ingreso(): void
    {
        $this->actorFinanciero();
        $cuota = $this->cuota($this->atencionFinanciera());
        $url = route('cuotas.recaudos.store', $cuota);
        [$estado, , $destino] = $this->competir($url, $this->intencionMovimiento($cuota), $url, $this->intencionMovimiento($cuota), 'remisiones_eps');
        $this->assertSame(302, $estado);
        $recaudo = $cuota->recaudos()->sole();
        $this->assertSame(route('cuotas.recaudos.resultado', [$cuota, $recaudo]), $destino);
        $this->assertSame('PAGADA', $cuota->estadoCuota());
        $this->assertSame(1, Auditoria::query()->where('accion', 'RECAUDO_REGISTRADO')->where('registro_id', $recaudo->id)->count());
    }

    public function test_mysql_restricciones_de_anulacion_y_recaudo_y_rollback_atomico(): void
    {
        $actor = $this->actorFinanciero();
        $pago = PagoParticular::factory()->for($this->liquidacionParticular($actor))->create();
        $atencion = $this->atencionFinanciera();
        $confirmacion = $this->confirmacionCuota($atencion);
        $cuota = $this->cuota($this->atencionFinanciera());
        $datos = $this->intencionMovimiento($cuota);
        Auditoria::creating(fn () => DB::select('SELECT id FROM tabla_qa_auditoria_ausente'));
        try {
            $this->postJson(route('pagos-particulares.anulaciones.store'), ['numero_recibo' => $pago->numero_recibo, 'motivo_anulacion' => 'Prueba.', 'confirmacion' => '1'])->assertServiceUnavailable();
            $this->postJson(route('cuotas.liquidaciones.store', $atencion), $confirmacion)->assertServiceUnavailable();
            $this->postJson(route('cuotas.recaudos.store', $cuota), $datos)->assertServiceUnavailable();
        } finally {
            Auditoria::flushEventListeners();
        }
        $this->assertSame('REGISTRADO', $pago->fresh()->estado);
        $this->assertFalse(Liquidacion::query()->where('atencion_medica_id', $atencion->id)->exists());
        $this->assertFalse($cuota->recaudos()->exists());
        $this->postJson(route('cuotas.recaudos.store', $cuota), $datos)->assertRedirect();
        $registrado = $cuota->recaudoVigente()->sole();
        foreach ([
            fn () => DB::table('pagos_particulares')->where('id', $pago->id)->update(['estado' => 'ANULADO']),
            fn () => DB::table('recaudos_cuota_moderadora')->where('id', $registrado->id)->update(['estado' => 'ANULADO']),
            fn () => RecaudoCuotaModeradora::factory()->for($cuota)->create(['creado_por' => $actor->id]),
        ] as $cambioInvalido) {
            try {
                $cambioInvalido();
                $this->fail('MySQL aceptó una operación incompatible.');
            } catch (QueryException $error) {
                $this->assertContains((int) $error->errorInfo[1], [1644, 3819, 1062]);
            }
        }
        $this->assertSame('REGISTRADO', $registrado->fresh()->estado);
    }

    /** @return array{int, list<string>, ?string} */
    private function competir(string $urlPrimera, array $primera, string $urlSegunda, array $segunda, string $recurso): array
    {
        DB::disconnect();
        [$padre, $hijo] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();
        $this->assertGreaterThanOrEqual(0, $pid);
        if ($pid === 0) {
            fclose($padre);
            stream_set_timeout($hijo, 15);
            try {
                if (fgets($hijo) !== "iniciar\n") {
                    exit(1);
                }
                fwrite($hijo, DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
                $respuesta = $this->postJson($urlSegunda, $segunda);
                fwrite($hijo, json_encode([$respuesta->getStatusCode(), $respuesta->getStatusCode() === 422 ? array_keys($respuesta->json('errors')) : [], $respuesta->headers->get('Location')], JSON_THROW_ON_ERROR)."\n");
                exit(0);
            } catch (Throwable $error) {
                fwrite(STDERR, $error::class.PHP_EOL);
                exit(1);
            }
        }

        fclose($hijo);
        stream_set_timeout($padre, 15);
        try {
            DB::beginTransaction();
            $this->postJson($urlPrimera, $primera)->assertRedirect();
            fwrite($padre, "iniciar\n");
            $conexion = (int) fgets($padre);
            $limite = microtime(true) + 7;
            do {
                $espera = DB::selectOne('SELECT recurso.OBJECT_NAME AS tabla FROM performance_schema.data_lock_waits espera
                    JOIN performance_schema.threads hilo ON hilo.THREAD_ID = espera.REQUESTING_THREAD_ID
                    JOIN performance_schema.data_locks recurso ON recurso.ENGINE_LOCK_ID = espera.REQUESTING_ENGINE_LOCK_ID
                    WHERE hilo.PROCESSLIST_ID = ?', [$conexion]);
                if ($espera !== null) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $limite);
            $this->assertSame($recurso, $espera?->tabla, 'La segunda conexión debe esperar al bloqueo de la primera.');
            DB::commit();
            $salida = fgets($padre);
            $this->assertNotFalse($salida);
            $resultado = json_decode($salida, true, flags: JSON_THROW_ON_ERROR);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            fclose($padre);
            pcntl_waitpid($pid, $estado);
        }
        $this->assertTrue(pcntl_wifexited($estado));
        $this->assertSame(0, pcntl_wexitstatus($estado));

        return $resultado;
    }
}
