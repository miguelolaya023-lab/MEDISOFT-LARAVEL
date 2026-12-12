<?php

namespace Tests\Concerns;

use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\Eps;
use App\Models\Liquidacion;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\TramiteCobroEps;
use App\Models\User;
use Database\Seeders\SecuritySeeder;
use Database\Seeders\SprintCuatroPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

trait PreparaTramitesEps
{
    protected function actorTramites(): User
    {
        $this->seed([SecuritySeeder::class, SprintCuatroPermissionsSeeder::class]);
        $actor = User::factory()->for(Rol::query()->where('nombre', 'Administrativo')->sole())->create();
        $this->actingAs($actor);
        $disco = Storage::fake('soportes-tramites-'.getmypid());
        $this->assertStringStartsWith(storage_path('framework/testing/disks/'), $disco->path(''));
        Storage::set('soportes_eps', $disco);

        return $actor;
    }

    protected function cuotaParaTramite(User $actor, string $valor = '10000.00', ?Eps $eps = null): Liquidacion
    {
        $remision = RemisionEps::factory()->for($eps ?? Eps::factory()->create())->create(['estado' => 'USADA']);
        $cita = Cita::factory()->create(['modalidad' => 'EPS', 'valor_base' => null, 'remision_id' => $remision->id,
            'paciente_id' => $remision->paciente_id, 'estado' => 'ATENDIDA']);
        $atencion = AtencionMedica::factory()->for($cita)->create(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()->subDay()]);

        return Liquidacion::query()->create(['atencion_medica_id' => $atencion->id, 'modalidad' => 'EPS',
            'valor_total' => $valor, 'fecha_liquidacion' => now(), 'creado_por' => $actor->id]);
    }

    protected function tramiteCreado(User $actor, ?Eps $eps = null): TramiteCobroEps
    {
        $cuota = $this->cuotaParaTramite($actor, eps: $eps);
        $this->postJson(route('tramites-eps.creacion.store', $cuota->atencion_medica_id), ['confirmacion' => '1'])->assertRedirect();

        return TramiteCobroEps::query()->where('atencion_medica_id', $cuota->atencion_medica_id)->sole();
    }

    protected function archivoPdf(): UploadedFile
    {
        $pdf = "%PDF-1.4\n";
        $posiciones = [];
        foreach (['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>'] as $indice => $contenido) {
            $posiciones[] = strlen($pdf);
            $pdf .= ($indice + 1)." 0 obj\n{$contenido}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 4\n0000000000 65535 f \n";
        foreach ($posiciones as $posicion) {
            $pdf .= sprintf("%010d 00000 n \n", $posicion);
        }
        $pdf .= "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('Autorización ficticia.pdf', $pdf);
    }

    protected function datosSoporte(): array
    {
        return ['archivo' => $this->archivoPdf(), 'tipo_soporte' => 'AUTORIZACION', 'confirmacion' => '1', 'observacion' => 'Observación ficticia de soporte'];
    }

    protected function datosRadicado(string $numero = '0001'): array
    {
        return ['fecha_radicacion' => now('America/Bogota')->toDateString(), 'numero_radicado' => $numero, 'confirmacion' => '1'];
    }
}
