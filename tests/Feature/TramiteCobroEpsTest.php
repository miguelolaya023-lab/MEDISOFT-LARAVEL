<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\RecaudoCuotaModeradora;
use App\Models\SoporteTramiteEps;
use App\Models\TramiteCobroEps;
use App\Services\ArchivosSoporteEps;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparaTramitesEps;
use Tests\TestCase;

class TramiteCobroEpsTest extends TestCase
{
    use PreparaTramitesEps, RefreshDatabase;

    public static function cuotas(): array
    {
        return [['0.00', 'EXENTA'], ['10000.00', 'PENDIENTE_PAGO'], ['10000.00', 'PAGADA']];
    }

    #[DataProvider('cuotas')]
    public function test_crea_tramite_unico_con_relaciones_derivadas(string $valor, string $estado): void
    {
        $actor = $this->actorTramites();
        $cuota = $this->cuotaParaTramite($actor, $valor);
        if ($estado === 'PAGADA') {
            RecaudoCuotaModeradora::factory()->for($cuota, 'liquidacion')->create();
        }
        $atencion = $cuota->atencion;
        $vista = route('tramites-eps.creacion.show', $atencion);
        $this->get(route('tramites-eps.creacion.index'))->assertOk()->assertSee($atencion->cita->remision->eps->nombre);
        $this->get($vista)->assertOk()->assertSee($estado)->assertSee($valor.' COP');
        $this->postJson($vista, ['confirmacion' => '1', 'paciente_id' => 123])->assertUnprocessable();
        $this->assertDatabaseCount('tramites_cobro_eps', 0);
        $this->postJson($vista, ['confirmacion' => '1'])->assertRedirect($vista);
        $this->postJson($vista, ['confirmacion' => '1'])->assertRedirect($vista);
        $tramite = TramiteCobroEps::query()->sole();
        $this->assertSame($atencion->cita->remision->eps_id, $tramite->eps_id);
        $this->assertTrue($cuota->is($tramite->liquidacion));
        $this->get($vista)->assertSee($tramite->numero_tramite)->assertSee('PENDIENTE');
        $this->assertSame(1, Auditoria::query()->where('accion', 'TRAMITE_EPS_CREADO')->count());
    }

    public function test_rechaza_sin_cuota_o_atencion_elegible(): void
    {
        $actor = $this->actorTramites();
        $cuota = $this->cuotaParaTramite($actor);
        $atencion = $cuota->atencion;
        $cuota->delete();
        $url = route('tramites-eps.creacion.store', $atencion);
        $this->postJson($url, ['confirmacion' => '1'])->assertJsonValidationErrors('atencion');
        $atencion->forceFill(['estado' => 'EN_CURSO'])->save();
        $this->postJson($url, ['confirmacion' => '1'])->assertUnprocessable();
        $this->assertDatabaseCount('tramites_cobro_eps', 0);
    }

    public function test_soporte_privado_descargable_solo_en_su_tramite_y_con_permiso(): void
    {
        $actor = $this->actorTramites();
        $tramite = $this->tramiteCreado($actor);
        $otro = $this->tramiteCreado($actor);
        $datos = $this->datosSoporte();
        $contenido = file_get_contents($datos['archivo']->getPathname());
        $this->post(route('tramites-eps.soportes.store', $tramite), $datos)->assertRedirect();
        $soporte = SoporteTramiteEps::query()->sole();
        $this->assertNotSame($datos['observacion'], $soporte->getRawOriginal('observacion'));
        $this->assertSame($datos['observacion'], $soporte->observacion);
        $this->assertSame($contenido, Storage::disk('soportes_eps')->get($soporte->ruta_privada));
        $this->get(route('tramites-eps.soportes.show', $tramite))->assertOk()->assertSee($soporte->nombre_archivo)->assertDontSee($soporte->ruta_privada);
        $url = route('tramites-eps.soportes.download', [$tramite, $soporte]);
        $descarga = $this->get($url)->assertOk()->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString(rawurlencode($soporte->nombre_archivo), $descarga->headers->get('Content-Disposition'));
        $this->assertSame($contenido, $descarga->streamedContent());
        $this->get(route('tramites-eps.soportes.download', [$otro, $soporte]))->assertNotFound();
        $actor->rol->permisos()->detach($actor->rol->permisos()->where('codigo', 'RF-044')->sole()->id);
        $this->get($url)->assertForbidden();
        $this->get(route('tramites-eps.radicaciones.show', $tramite))->assertOk()->assertDontSee($soporte->nombre_archivo);
    }

    public function test_rechaza_errores_de_carga_limites_rutas_formato_y_tipo(): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $url = route('tramites-eps.soportes.store', $tramite);
        $pdf = $this->archivoPdf();
        foreach ([
            UploadedFile::fake()->createWithContent('soporte.pdf', 'Formato de texto'),
            UploadedFile::fake()->createWithContent('soporte.pdf', "%PDF-1.4\nDocumento incompleto\n%%EOF"),
            UploadedFile::fake()->createWithContent('soporte.png', "\x89PNG\r\n\x1a\n"),
            UploadedFile::fake()->createWithContent('soporte.jpg', file_get_contents($pdf->getPathname())),
            UploadedFile::fake()->createWithContent('soporte.pdf', str_repeat('a', ArchivosSoporteEps::MAX_BYTES + 1)),
            UploadedFile::fake()->createWithContent('carpeta/soporte.pdf', 'Documento'),
        ] as $archivo) {
            $this->postJson($url, array_replace($this->datosSoporte(), ['archivo' => $archivo]))->assertJsonValidationErrors('archivo');
        }
        $this->postJson($url, array_replace($this->datosSoporte(), ['tipo_soporte' => 'DESCONOCIDO']))->assertJsonValidationErrors('tipo_soporte');
        $this->postJson($url, $this->datosSoporte() + ['ruta_privada' => 'otra'])->assertJsonValidationErrors('solicitud');
        $this->assertDatabaseCount('soportes_tramite_eps', 0);
        $this->assertEmpty(Storage::disk('soportes_eps')->allFiles());
    }

    public function test_admite_imagenes_reales_y_pdf_en_limite_exacto(): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $pdf = $this->archivoPdf();
        $archivos = [
            'copia.jpg' => base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAACAAMDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAABQb/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCEApCj/9k=', true),
            'copia.png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAMAAAACCAIAAAASFvFNAAAAFUlEQVR42mNsdl3NwMDAwMDAxAADABoqAXfT0QvAAAAAAElFTkSuQmCC', true),
            'limite.pdf' => str_pad(file_get_contents($pdf->getPathname()), ArchivosSoporteEps::MAX_BYTES, ' '),
        ];
        foreach ($archivos as $nombre => $contenido) {
            $datos = array_replace($this->datosSoporte(), ['archivo' => UploadedFile::fake()->createWithContent($nombre, $contenido)]);
            $this->postJson(route('tramites-eps.soportes.store', $tramite), $datos)->assertRedirect();
        }
        $this->assertSame(3, $tramite->soportes()->count());
        $this->assertSame(ArchivosSoporteEps::MAX_BYTES, $tramite->soportes()->max('tamano_bytes'));
    }

    public function test_radicacion_exige_soporte_integro_fecha_valida_y_numero_unico_por_eps(): void
    {
        $actor = $this->actorTramites();
        $primero = $this->tramiteCreado($actor);
        $mismaEps = $this->tramiteCreado($actor, $primero->liquidacion->atencion->cita->remision->eps);
        $otraEps = $this->tramiteCreado($actor);
        $radicar = fn ($tramite) => route('tramites-eps.radicaciones.store', $tramite);
        $this->postJson($radicar($primero), $this->datosRadicado(' ab-0001 '))->assertJsonValidationErrors('soporte');
        foreach ([$primero, $mismaEps, $otraEps] as $tramite) {
            $this->post(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())->assertRedirect();
        }
        foreach ([now()->addDays(2), now()->subDays(3)] as $fecha) {
            $this->postJson($radicar($primero), array_replace($this->datosRadicado(), ['fecha_radicacion' => $fecha->toDateString()]))
                ->assertJsonValidationErrors('fecha_radicacion');
        }
        $this->postJson($radicar($primero), $this->datosRadicado(' ab-0001 '))->assertRedirect();
        $this->assertSame('AB-0001', $primero->fresh()->numero_radicado);
        $this->postJson($radicar($primero), $this->datosRadicado('DISTINTO'))->assertJsonValidationErrors('estado');
        $this->postJson($radicar($mismaEps), $this->datosRadicado('AB-0001'))->assertJsonValidationErrors('numero_radicado');
        $this->postJson($radicar($otraEps), $this->datosRadicado('AB-0001'))->assertRedirect();
        $ruta = $mismaEps->soportes()->sole()->ruta_privada;
        Storage::disk('soportes_eps')->put($ruta, 'archivo distinto');
        $this->postJson($radicar($mismaEps), $this->datosRadicado())->assertJsonValidationErrors('soporte');
        $this->assertSame('PENDIENTE', $mismaEps->fresh()->estado);
        $this->postJson(route('tramites-eps.soportes.store', $primero), $this->datosSoporte())->assertJsonValidationErrors('estado');
        $this->assertSame(1, $primero->soportes()->count());
    }

    public static function decisiones(): array
    {
        return [['ACEPTADO', null], ['RECHAZADO', 'Evidencia ficticia de rechazo']];
    }

    #[DataProvider('decisiones')]
    public function test_conserva_decision_y_radicacion_al_cerrar(string $decision, ?string $motivo): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $url = route('tramites-eps.estados.store', $tramite);
        $datos = ['confirmacion' => '1', 'estado_anterior' => 'RADICADO', 'nuevo_estado' => $decision, 'observacion' => $motivo];
        $this->postJson($url, $datos)->assertJsonValidationErrors('nuevo_estado');
        $this->post(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())->assertRedirect();
        $this->postJson(route('tramites-eps.radicaciones.store', $tramite), $this->datosRadicado())->assertRedirect();
        $this->postJson($url, array_replace($datos, ['nuevo_estado' => 'CERRADO']))->assertJsonValidationErrors('nuevo_estado');
        $this->postJson($url, array_replace($datos, ['nuevo_estado' => 'RECHAZADO', 'observacion' => ' ']))->assertJsonValidationErrors('observacion');
        $this->postJson($url, $datos)->assertRedirect();
        $this->postJson($url, $datos)->assertJsonValidationErrors('nuevo_estado');
        $cierre = ['confirmacion' => '1', 'estado_anterior' => $decision, 'nuevo_estado' => 'CERRADO', 'observacion' => 'Cierre ficticio'];
        $this->postJson($url, $cierre)->assertRedirect();
        $this->postJson($url, $datos)->assertUnprocessable();
        $this->assertSame(['RADICADO', $decision], $tramite->decisiones()->pluck('estado_anterior')->all());
        $this->assertSame($motivo, $tramite->decisiones()->first()->observacion);
        $this->assertSame('0001', $tramite->fresh()->numero_radicado);
        $this->get($url)->assertOk()->assertSee('Cierre ficticio');
        $this->assertDatabaseCount('recaudos_cuota_moderadora', 0);
        $this->assertDatabaseCount('pagos_particulares', 0);
    }

    public function test_fallo_de_escritura_privada_no_confirma_una_referencia(): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $disco = \Mockery::mock(FilesystemAdapter::class);
        $disco->shouldReceive('putFileAs')->once()->andThrow(UnableToWriteFile::atLocation('ruta_interna_qa'));
        $disco->shouldReceive('delete')->once()->andReturn(true);
        Storage::set('soportes_eps', $disco);
        $this->postJson(route('tramites-eps.soportes.store', $tramite), $this->datosSoporte())
            ->assertServiceUnavailable()->assertDontSee('ruta_interna_qa');
        $this->assertSame(0, $tramite->soportes()->count());
        $this->assertDatabaseMissing('auditorias', ['accion' => 'SOPORTE_EPS_ADJUNTADO']);
    }

    public function test_cada_operacion_exige_su_permiso_antes_de_leer_o_validar(): void
    {
        $actor = $this->actorTramites();
        $tramite = $this->tramiteCreado($actor);
        $url = fn ($modulo, $accion, $id) => route("tramites-eps.{$modulo}.{$accion}", $id);
        foreach (['creacion' => 'RF-043', 'soportes' => 'RF-044', 'radicaciones' => 'RF-045', 'estados' => 'RF-046'] as $modulo => $codigo) {
            $permiso = $actor->rol->permisos()->where('codigo', $codigo)->sole();
            $actor->rol->permisos()->detach($permiso);
            $id = $modulo === 'creacion' ? $tramite->atencion_medica_id : $tramite->id;
            $this->postJson($url($modulo, 'store', $id), [])->assertForbidden()->assertDontSee($tramite->numero_tramite)
                ->assertHeader('Referrer-Policy', 'no-referrer');
            $this->get($url($modulo, 'show', $id))->assertForbidden();
            $actor->rol->permisos()->attach($permiso);
        }
        $actor->forceFill(['estado' => 'INACTIVO'])->save();
        $this->actingAs($actor->fresh())->post($url('estados', 'store', $tramite->id), ['nuevo_estado' => 'CERRADO'])->assertRedirect(route('login'));
        $this->assertSame('PENDIENTE', $tramite->fresh()->estado);
        $this->assertSame(0, $tramite->decisiones()->count());
    }

    public function test_busqueda_independiente_y_lectura_de_operaciones_conservan_el_negocio(): void
    {
        $actor = $this->actorTramites();
        $tramite = $this->tramiteCreado($actor);
        $auditorias = Auditoria::query()->count();
        foreach (['soportes', 'radicaciones', 'estados'] as $modulo) {
            $url = route("tramites-eps.{$modulo}.index");
            $this->get($url)->assertOk();
            $this->get($url.'?numero_tramite=invalido')->assertUnprocessable();
            $this->get($url.'?numero_tramite='.$tramite->numero_tramite)->assertRedirect(route("tramites-eps.{$modulo}.show", $tramite));
            $this->get(route("tramites-eps.{$modulo}.show", $tramite))->assertOk();
        }
        $this->assertSame($auditorias, Auditoria::query()->count());
        $this->assertDatabaseCount('soportes_tramite_eps', 0);
        $this->assertDatabaseCount('decisiones_tramite_eps', 0);
    }

    public function test_compensa_fallos_entre_archivo_referencia_y_auditoria(): void
    {
        $tramite = $this->tramiteCreado($this->actorTramites());
        $url = route('tramites-eps.soportes.store', $tramite);
        SoporteTramiteEps::creating(fn () => false);
        $this->postJson($url, $this->datosSoporte())->assertServiceUnavailable();
        $this->assertEmpty(Storage::disk('soportes_eps')->allFiles());
        SoporteTramiteEps::flushEventListeners();
        $this->post($url, $this->datosSoporte())->assertRedirect();
        $rutaBuena = $tramite->soportes()->sole()->ruta_privada;
        Auditoria::creating(fn () => DB::select('SELECT campo FROM tabla_qa_inexistente'));
        $this->postJson($url, $this->datosSoporte())->assertServiceUnavailable()->assertDontSee('tabla_qa_inexistente');
        $this->assertSame([$rutaBuena], Storage::disk('soportes_eps')->allFiles());
        $this->assertSame(1, $tramite->soportes()->count());
        $this->postJson(route('tramites-eps.radicaciones.store', $tramite), $this->datosRadicado())->assertServiceUnavailable();
        $this->assertSame('PENDIENTE', $tramite->fresh()->estado);
    }
}
