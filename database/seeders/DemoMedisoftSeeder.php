<?php

namespace Database\Seeders;

use App\Models\Departamento;
use App\Models\DisponibilidadMedica;
use App\Models\Eps;
use App\Models\HistoriaClinica;
use App\Models\Municipio;
use App\Models\Paciente;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class DemoMedisoftSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'MedisoftDemo2026*';

    /**
     * Siembra datos ficticios académicos para demostración integral de MEDISOFT.
     */
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        if (Departamento::query()->count() === 0) {
            Artisan::call('divipola:import');
        }

        $cali = Municipio::query()->where('codigo', '76001')->first();
        $bogota = Municipio::query()->where('codigo', '11001')->first();

        DB::transaction(function () use ($cali, $bogota): void {
            $rolAdmin = Rol::query()->where('nombre', 'Administrador')->firstOrFail();
            $rolMedico = Rol::query()->where('nombre', 'Médico')->firstOrFail();
            $rolAdministrativo = Rol::query()->where('nombre', 'Administrativo')->firstOrFail();

            User::query()->updateOrCreate(
                ['email' => 'admin.demo@medisoft.local'],
                [
                    'name' => 'Andrea Morales Demo',
                    'nombres' => 'Andrea',
                    'apellidos' => 'Morales Demo',
                    'tipo_documento' => 'CC',
                    'numero_documento' => '1000000001',
                    'telefono' => '3001000001',
                    'cargo' => 'Administradora del consultorio',
                    'estado' => 'activo',
                    'tipo_usuario' => User::TIPO_USUARIO_INTERNO,
                    'rol_id' => $rolAdmin->id,
                    'email_verified_at' => now(),
                    'password' => self::DEMO_PASSWORD,
                ],
            );

            $usuarioMedico = User::query()->updateOrCreate(
                ['email' => 'medico.demo@medisoft.local'],
                [
                    'name' => 'Dr. Camilo Rojas Demo',
                    'nombres' => 'Camilo',
                    'apellidos' => 'Rojas Demo',
                    'tipo_documento' => 'CC',
                    'numero_documento' => '1000000002',
                    'telefono' => '3001000002',
                    'cargo' => 'Médico general',
                    'estado' => 'activo',
                    'tipo_usuario' => User::TIPO_USUARIO_MEDICO,
                    'rol_id' => $rolMedico->id,
                    'email_verified_at' => now(),
                    'password' => self::DEMO_PASSWORD,
                ],
            );

            $perfilMedico = $usuarioMedico->medico()->updateOrCreate(
                ['user_id' => $usuarioMedico->id],
                [
                    'registro_profesional' => 'RM-DEMO-101',
                    'especialidad' => 'Medicina general',
                ],
            );

            User::query()->updateOrCreate(
                ['email' => 'adminis.demo@medisoft.local'],
                [
                    'name' => 'Valentina Castro Demo',
                    'nombres' => 'Valentina',
                    'apellidos' => 'Castro Demo',
                    'tipo_documento' => 'CC',
                    'numero_documento' => '1000000003',
                    'telefono' => '3001000003',
                    'cargo' => 'Auxiliar administrativa',
                    'estado' => 'activo',
                    'tipo_usuario' => User::TIPO_USUARIO_INTERNO,
                    'rol_id' => $rolAdministrativo->id,
                    'email_verified_at' => now(),
                    'password' => self::DEMO_PASSWORD,
                ],
            );

            User::query()->updateOrCreate(
                ['email' => 'inactivo.demo@medisoft.local'],
                [
                    'name' => 'Jorge Inactivo Demo',
                    'nombres' => 'Jorge',
                    'apellidos' => 'Inactivo Demo',
                    'tipo_documento' => 'CC',
                    'numero_documento' => '1000000004',
                    'telefono' => '3001000004',
                    'cargo' => 'Auxiliar anterior',
                    'estado' => 'inactivo',
                    'motivo_inactivacion' => 'Cuenta inactiva de demostración académica (RF-007.1).',
                    'tipo_usuario' => User::TIPO_USUARIO_INTERNO,
                    'rol_id' => $rolAdministrativo->id,
                    'email_verified_at' => now(),
                    'password' => self::DEMO_PASSWORD,
                ],
            );

            $hoy = now('America/Bogota')->startOfDay();
            foreach (range(0, 4) as $offset) {
                $fecha = $hoy->copy()->addDays($offset)->toDateString();
                $bloques = [
                    ['08:00:00', '12:00:00', 30],
                    ['14:00:00', '17:00:00', 30],
                ];
                if ($offset === 0) {
                    $bloques[] = ['17:00:00', '23:50:00', 10];
                }
                foreach ($bloques as [$inicio, $fin, $duracion]) {
                    $existe = DisponibilidadMedica::query()
                        ->where('medico_id', $perfilMedico->id)
                        ->whereDate('fecha', $fecha)
                        ->where('hora_inicio', $inicio)
                        ->exists();

                    if (! $existe) {
                        $perfilMedico->disponibilidades()->create([
                            'fecha' => $fecha,
                            'hora_inicio' => $inicio,
                            'hora_fin' => $fin,
                            'duracion_minutos' => $duracion,
                        ]);
                    }
                }
            }

            $epsSalud = Eps::query()->updateOrCreate(
                ['nit' => 'DEMO-900100200-1'],
                [
                    'nombre' => 'EPS Salud Demo S.A.',
                    'telefono' => '6025550101',
                    'correo_electronico' => 'tramites.salud@epsdemo.local',
                    'direccion' => 'Calle 5 # 10-20 (Ficticia)',
                    'ciudad' => $cali?->nombre ?? 'Cali',
                    'departamento_codigo' => $cali?->departamento_codigo,
                    'municipio_codigo' => $cali?->codigo,
                    'estado' => 'ACTIVA',
                ],
            );

            Eps::query()->updateOrCreate(
                ['nit' => 'DEMO-900100201-2'],
                [
                    'nombre' => 'EPS Bienestar Académico',
                    'telefono' => '6015550202',
                    'correo_electronico' => 'radicacion@bienestardemo.local',
                    'direccion' => 'Carrera 15 # 45-12 (Ficticia)',
                    'ciudad' => $bogota?->nombre ?? 'Bogotá, D.C.',
                    'departamento_codigo' => $bogota?->departamento_codigo,
                    'municipio_codigo' => $bogota?->codigo,
                    'estado' => 'ACTIVA',
                ],
            );

            $pacienteParticular = Paciente::query()->updateOrCreate(
                ['tipo_documento' => 'CC', 'numero_documento' => '2000000001'],
                [
                    'nombres' => 'Laura',
                    'apellidos' => 'Gómez Demo',
                    'fecha_nacimiento' => '1994-05-12',
                    'sexo' => 'FEMENINO',
                    'telefono' => '3102000001',
                    'correo_electronico' => 'laura.demo@pacientes.local',
                    'direccion' => 'Avenida 6 # 20-30 (Ficticia)',
                    'ciudad' => $cali?->nombre ?? 'Cali',
                    'departamento_codigo' => $cali?->departamento_codigo,
                    'municipio_codigo' => $cali?->codigo,
                    'tipo_paciente' => 'PARTICULAR',
                ],
            );
            HistoriaClinica::query()->firstOrCreate(['paciente_id' => $pacienteParticular->id], ['fecha_apertura' => now()]);

            $pacienteEps = Paciente::query()->updateOrCreate(
                ['tipo_documento' => 'CC', 'numero_documento' => '2000000002'],
                [
                    'nombres' => 'Carlos',
                    'apellidos' => 'Pérez Demo',
                    'fecha_nacimiento' => '1988-11-03',
                    'sexo' => 'MASCULINO',
                    'telefono' => '3102000002',
                    'correo_electronico' => 'carlos.demo@pacientes.local',
                    'direccion' => 'Calle 9 # 34-18 (Ficticia)',
                    'ciudad' => $cali?->nombre ?? 'Cali',
                    'departamento_codigo' => $cali?->departamento_codigo,
                    'municipio_codigo' => $cali?->codigo,
                    'tipo_paciente' => 'EPS',
                ],
            );
            HistoriaClinica::query()->firstOrCreate(['paciente_id' => $pacienteEps->id], ['fecha_apertura' => now()]);

            $pacienteInactivo = Paciente::query()->updateOrCreate(
                ['tipo_documento' => 'CC', 'numero_documento' => '2000000003'],
                [
                    'nombres' => 'Sofía',
                    'apellidos' => 'Inactiva Demo',
                    'fecha_nacimiento' => '1991-02-20',
                    'sexo' => 'FEMENINO',
                    'telefono' => '3102000003',
                    'correo_electronico' => null,
                    'direccion' => 'Carrera 4 # 12-05 (Ficticia)',
                    'ciudad' => $cali?->nombre ?? 'Cali',
                    'departamento_codigo' => $cali?->departamento_codigo,
                    'municipio_codigo' => $cali?->codigo,
                    'tipo_paciente' => 'PARTICULAR',
                ],
            );
            $pacienteInactivo->estado = 'INACTIVO';
            $pacienteInactivo->motivo_inactivacion = 'Paciente inactivo de demostración académica (RF-012.1).';
            $pacienteInactivo->save();
            HistoriaClinica::query()->firstOrCreate(['paciente_id' => $pacienteInactivo->id], ['fecha_apertura' => now()]);

            foreach (['REM-DEMO-001', 'REM-DEMO-002'] as $numeroRemision) {
                $remision = RemisionEps::query()->firstOrNew([
                    'eps_id' => $epsSalud->id,
                    'numero_remision' => $numeroRemision,
                ]);
                if (! $remision->exists) {
                    $remision->fill([
                        'paciente_id' => $pacienteEps->id,
                        'fecha_remision' => $hoy->toDateString(),
                        'vigencia_hasta' => $hoy->copy()->addDays(30)->toDateString(),
                        'servicio_autorizado' => 'Consulta de medicina general (ficticia)',
                        'observacion' => 'Remisión de demostración lista para agendar (RF-025).',
                    ]);
                    $remision->estado = 'VIGENTE';
                    $remision->save();
                }
            }
        });
    }
}
