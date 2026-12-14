<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SprintCincoPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $catalogo = ['RF-047' => 'Consultar trámite de cobro EPS', 'RF-048' => 'Listar trámites EPS', 'RF-049' => 'Informe de atenciones', 'RF-050' => 'Informe de ingresos particulares', 'RF-051' => 'Informe de recaudos de cuota moderadora', 'RF-052' => 'Informe de remisiones por EPS', 'RF-053' => 'Informe de trámites EPS', 'RF-062' => 'Exportar informes', 'RF-063' => 'Consultar auditoría'];
            $ids = [];
            foreach ($catalogo as $codigo => $descripcion) {
                $ids[$codigo] = Permiso::query()->firstOrCreate(compact('codigo'), compact('descripcion'))->id;
            }
            foreach (['Administrador', 'Médico', 'Administrativo'] as $rol) {
                $asignados = $ids;
                if ($rol !== 'Administrador') {
                    unset($asignados['RF-063']);
                }
                Rol::where('nombre', $rol)->sole()->permisos()->syncWithoutDetaching(array_values($asignados));
            }
        });
    }
}
