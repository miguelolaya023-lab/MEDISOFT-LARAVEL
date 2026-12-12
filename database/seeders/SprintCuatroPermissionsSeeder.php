<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SprintCuatroPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $catalogo = [
                'RF-037' => 'Anular pago particular',
                'RF-038' => 'Liquidar cuota moderadora',
                'RF-039' => 'Registrar recaudo',
                'RF-040' => 'Emitir comprobante de cuota moderadora',
                'RF-041' => 'Consultar recaudos',
                'RF-042' => 'Anular recaudo',
                'RF-043' => 'Crear trámite de cobro EPS',
                'RF-044' => 'Adjuntar soporte',
                'RF-045' => 'Registrar radicación simulada',
                'RF-046' => 'Actualizar estado de trámite EPS',
            ];
            $permisos = [];
            foreach ($catalogo as $codigo => $descripcion) {
                $permisos[] = Permiso::query()->firstOrCreate(['codigo' => $codigo], ['descripcion' => $descripcion])->id;
            }

            foreach (['Administrador', 'Médico', 'Administrativo'] as $nombre) {
                Rol::query()->where('nombre', $nombre)->sole()->permisos()->syncWithoutDetaching($permisos);
            }
        });
    }
}
