<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Siembra el catálogo completo de roles base y los 60 permisos funcionales de MEDISOFT.
     */
    public function run(): void
    {
        $this->call([
            SecuritySeeder::class,
            PacientePermissionsSeeder::class,
            AntecedentePermissionsSeeder::class,
            EpsPermissionsSeeder::class,
            RemisionPermissionsSeeder::class,
            DisponibilidadPermissionsSeeder::class,
            CitaPermissionsSeeder::class,
            CitaEpsPermissionsSeeder::class,
            CitaReprogramacionPermissionsSeeder::class,
            CitaCancelacionPermissionsSeeder::class,
            AgendaDiariaPermissionsSeeder::class,
            NotificacionCitaPermissionsSeeder::class,
            AtencionMedicaPermissionsSeeder::class,
            CicloClinicoPermissionsSeeder::class,
            TratamientoPermissionsSeeder::class,
            FormulaMedicaPermissionsSeeder::class,
            HistoriaClinicaPermissionsSeeder::class,
            HistorialConsultasPermissionsSeeder::class,
            LiquidacionParticularPermissionsSeeder::class,
            PagoParticularPermissionsSeeder::class,
            ComprobanteParticularPermissionsSeeder::class,
            ConsultaPagoParticularPermissionsSeeder::class,
            HistorialPagosPermissionsSeeder::class,
            SprintCuatroPermissionsSeeder::class,
            SprintCincoPermissionsSeeder::class,
        ]);
    }
}
