<?php

use App\Http\Controllers\AgendaDiariaController;
use App\Http\Controllers\AntecedenteClinicoController;
use App\Http\Controllers\AtencionClinicaController;
use App\Http\Controllers\AtencionMedicaController;
use App\Http\Controllers\CitaCancelacionController;
use App\Http\Controllers\CitaEpsController;
use App\Http\Controllers\CitaParticularController;
use App\Http\Controllers\CitaReprogramacionController;
use App\Http\Controllers\ComprobanteParticularController;
use App\Http\Controllers\ConsultaPagoParticularController;
use App\Http\Controllers\DisponibilidadMedicaController;
use App\Http\Controllers\EpsController;
use App\Http\Controllers\FormulaMedicaController;
use App\Http\Controllers\HistoriaClinicaController;
use App\Http\Controllers\HistorialConsultasController;
use App\Http\Controllers\HistorialPagosPacienteController;
use App\Http\Controllers\LiquidacionParticularController;
use App\Http\Controllers\NotificacionCitaController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\PacienteStateController;
use App\Http\Controllers\PagoParticularController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RemisionEpsController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TratamientoController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\PreventClinicalResponseCaching;
use App\Models\AntecedenteClinico;
use App\Models\AtencionMedica;
use App\Models\Cita;
use App\Models\DisponibilidadMedica;
use App\Models\Eps;
use App\Models\HistoriaClinica;
use App\Models\Paciente;
use App\Models\RemisionEps;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));
Route::middleware(['auth', 'active'])->group(function () {
    Route::middleware(PreventClinicalResponseCaching::class)->group(function (): void {
        require __DIR__.'/s4_finanzas.php';
        require __DIR__.'/s4_consulta.php';
        require __DIR__.'/s4_tramites.php';
        require __DIR__.'/s5.php';
    });
    Route::get('/dashboard', fn () => view('dashboard'))->middleware('verified')->name('dashboard');
    Route::get('/citas/eps/create', [CitaEpsController::class, 'create'])->name('citas.eps.create');
    Route::post('/citas/eps', [CitaEpsController::class, 'store'])->name('citas.eps.store');
    Route::get('/citas/eps/{cita}/confirmacion', [CitaEpsController::class, 'confirmation'])->whereNumber('cita')->can('confirmEps', 'cita')->name('citas.eps.confirmation');
    Route::get('/citas/particulares/create', [CitaParticularController::class, 'create'])->name('citas.create');
    Route::post('/citas/particulares', [CitaParticularController::class, 'store'])->name('citas.store');
    Route::get('/citas/{cita}/confirmacion', [CitaParticularController::class, 'confirmation'])->whereNumber('cita')->can('confirm', 'cita')->name('citas.confirmation');
    Route::get('/citas/reprogramar', [CitaReprogramacionController::class, 'index'])->can('reprogram', Cita::class)->name('citas.reprogramar.index');
    Route::get('/citas/{citaId}/reprogramar', [CitaReprogramacionController::class, 'edit'])->whereNumber('citaId')->can('reprogram', Cita::class)->name('citas.reprogramar.edit');
    Route::patch('/citas/{citaId}/reprogramar', [CitaReprogramacionController::class, 'update'])->whereNumber('citaId')->can('reprogram', Cita::class)->name('citas.reprogramar.update');
    Route::get('/citas/cancelar', [CitaCancelacionController::class, 'index'])->can('cancel', Cita::class)->name('citas.cancelar.index');
    Route::get('/citas/{citaId}/cancelar', [CitaCancelacionController::class, 'show'])->whereNumber('citaId')->can('cancel', Cita::class)->name('citas.cancelar.show');
    Route::patch('/citas/{citaId}/cancelar', [CitaCancelacionController::class, 'update'])->whereNumber('citaId')->can('cancel', Cita::class)->name('citas.cancelar.update');
    Route::get('/agenda/diaria', AgendaDiariaController::class)->can('consultarAgendaDiaria', Cita::class)->middleware('cache.headers:no_store;private')->name('agenda.diaria.index');
    Route::prefix('pagos-particulares/liquidaciones')->name('pagos-particulares.liquidaciones.')
        ->middleware(PreventClinicalResponseCaching::class)->can('liquidarParticular')->group(function () {
            Route::get('/', [LiquidacionParticularController::class, 'index'])->name('index');
            Route::get('/{atencionId}', [LiquidacionParticularController::class, 'show'])->whereNumber('atencionId')->name('show');
            Route::post('/{atencionId}', [LiquidacionParticularController::class, 'store'])->whereNumber('atencionId')->name('store');
        });
    Route::prefix('pagos-particulares/pagos')->name('pagos-particulares.pagos.')
        ->middleware(PreventClinicalResponseCaching::class)->can('registrarPagoParticular')->group(function () {
            Route::get('/', [PagoParticularController::class, 'index'])->name('index');
            Route::get('/{liquidacionId}', [PagoParticularController::class, 'show'])->whereNumber('liquidacionId')->name('show');
            Route::post('/{liquidacionId}', [PagoParticularController::class, 'store'])->whereNumber('liquidacionId')->name('store');
            Route::get('/{liquidacionId}/resultado/{pagoId}', [PagoParticularController::class, 'resultado'])
                ->whereNumber(['liquidacionId', 'pagoId'])->name('resultado');
        });
    Route::middleware('cache.headers:no_store;private')->group(function () {
        Route::get('/notificaciones/citas', [NotificacionCitaController::class, 'index'])->can('notificarCita', Cita::class)->name('notificaciones.citas.index');
        Route::post('/citas/{cita}/notificaciones', [NotificacionCitaController::class, 'store'])->whereNumber('cita')->can('notificarCita', 'cita')->name('notificaciones.citas.store');
        Route::get('/citas/{cita}/notificaciones/{intento}', [NotificacionCitaController::class, 'show'])->whereNumber(['cita', 'intento'])->can('notificarCita', 'cita')->name('notificaciones.citas.show');
    });
    Route::prefix('pagos-particulares/comprobantes')->name('pagos-particulares.comprobantes.')
        ->middleware(PreventClinicalResponseCaching::class)->can('emitirComprobanteParticular')->group(function () {
            Route::get('/', [ComprobanteParticularController::class, 'index'])->name('index');
            Route::get('/buscar', [ComprobanteParticularController::class, 'buscar'])->name('buscar');
        });
    Route::get('/pagos-particulares/consultas', ConsultaPagoParticularController::class)
        ->middleware(PreventClinicalResponseCaching::class)->can('consultarPagosParticulares')->name('pagos-particulares.consultas.index');
    Route::get('/atenciones/iniciar', [AtencionMedicaController::class, 'index'])->can('verAgendaClinica', Cita::class)->name('atenciones.index');
    Route::get('/atenciones/{atencion}', [AtencionClinicaController::class, 'show'])->whereNumber('atencion')->can('view', 'atencion')->middleware('cache.headers:no_store;private')->name('atenciones.clinica.show');
    Route::patch('/atenciones/{atencion}/motivo', [AtencionClinicaController::class, 'motivo'])->whereNumber('atencion')->can('registrarMotivo', 'atencion')->name('atenciones.clinica.motivo');
    Route::patch('/atenciones/{atencion}/diagnostico', [AtencionClinicaController::class, 'diagnostico'])->whereNumber('atencion')->can('registrarDiagnostico', 'atencion')->name('atenciones.clinica.diagnostico');
    Route::post('/atenciones/{atencion}/finalizar', [AtencionClinicaController::class, 'finalizar'])->whereNumber('atencion')->can('finalizar', 'atencion')->name('atenciones.clinica.finalizar');
    Route::middleware(PreventClinicalResponseCaching::class)->name('atenciones.clinica.tratamientos.')->group(function () {
        Route::get('/atenciones/tratamientos', [TratamientoController::class, 'atenciones'])->can('listarTratamientos', AtencionMedica::class)->name('atenciones');
        Route::get('/atenciones/{atencion}/tratamientos', [TratamientoController::class, 'index'])->whereNumber('atencion')->can('registrarTratamiento', 'atencion')->name('index');
        Route::post('/atenciones/{atencion}/tratamientos', [TratamientoController::class, 'store'])->whereNumber('atencion')->can('registrarTratamiento', 'atencion')->name('store');
        Route::patch('/atenciones/{atencion}/tratamientos/{tratamiento}', [TratamientoController::class, 'update'])->whereNumber(['atencion', 'tratamiento'])->can('registrarTratamiento', 'atencion')->name('update');
    });
    Route::middleware(PreventClinicalResponseCaching::class)->name('atenciones.clinica.formulas.')->group(function () {
        Route::get('/atenciones/formulas', [FormulaMedicaController::class, 'atenciones'])->can('listarFormulasMedicas', AtencionMedica::class)->name('atenciones');
        Route::get('/atenciones/{atencion}/formulas', [FormulaMedicaController::class, 'index'])->whereNumber('atencion')->can('registrarFormulaMedica', 'atencion')->name('index');
        Route::post('/atenciones/{atencion}/formulas', [FormulaMedicaController::class, 'store'])->whereNumber('atencion')->can('registrarFormulaMedica', 'atencion')->name('store');
    });
    Route::get('/citas/{citaId}/atencion', [AtencionMedicaController::class, 'show'])->whereNumber('citaId')->can('startAttendance', Cita::class)->middleware('cache.headers:no_store;private')->name('atenciones.show');
    Route::post('/citas/{citaId}/atencion', [AtencionMedicaController::class, 'store'])->whereNumber('citaId')->can('startAttendance', Cita::class)->name('atenciones.store');
    Route::get('/disponibilidad', [DisponibilidadMedicaController::class, 'index'])->can('viewAny', DisponibilidadMedica::class)->name('disponibilidad.index');
    Route::post('/disponibilidad', [DisponibilidadMedicaController::class, 'store'])->name('disponibilidad.store');
    Route::get('/disponibilidad/{disponibilidad}/edit', [DisponibilidadMedicaController::class, 'edit'])->whereNumber('disponibilidad')->can('update', 'disponibilidad')->name('disponibilidad.edit');
    Route::match(['put', 'patch'], '/disponibilidad/{disponibilidad}', [DisponibilidadMedicaController::class, 'update'])->whereNumber('disponibilidad')->name('disponibilidad.update');
    Route::get('/remisiones', [RemisionEpsController::class, 'index'])->name('remisiones.index');
    Route::get('/remisiones/buscar', [RemisionEpsController::class, 'search'])->name('remisiones.search');
    Route::get('/remisiones/create', [RemisionEpsController::class, 'create'])->can('create', RemisionEps::class)->name('remisiones.create');
    Route::post('/remisiones', [RemisionEpsController::class, 'store'])->name('remisiones.store');
    Route::get('/remisiones/{remision}/edit', [RemisionEpsController::class, 'edit'])->whereNumber('remision')->can('update', 'remision')->name('remisiones.edit');
    Route::match(['put', 'patch'], '/remisiones/{remision}', [RemisionEpsController::class, 'update'])->whereNumber('remision')->name('remisiones.update');
    Route::get('/remisiones/{remision}/estado', [RemisionEpsController::class, 'state'])->whereNumber('remision')->can('changeState', 'remision')->name('remisiones.state');
    Route::patch('/remisiones/{remision}/estado', [RemisionEpsController::class, 'changeState'])->whereNumber('remision')->name('remisiones.changeState');
    Route::get('/remisiones/{remision}', [RemisionEpsController::class, 'show'])->whereNumber('remision')->can('view', 'remision')->name('remisiones.show');
    Route::get('/eps', [EpsController::class, 'index'])->name('eps.index');
    Route::get('/eps/buscar', [EpsController::class, 'search'])->name('eps.search');
    Route::get('/eps/create', [EpsController::class, 'create'])->can('create', Eps::class)->name('eps.create');
    Route::post('/eps', [EpsController::class, 'store'])->name('eps.store');
    Route::get('/eps/{eps}/edit', [EpsController::class, 'edit'])->whereNumber('eps')->can('update', 'eps')->name('eps.edit');
    Route::match(['put', 'patch'], '/eps/{eps}', [EpsController::class, 'update'])->whereNumber('eps')->name('eps.update');
    Route::get('/eps/{eps}', [EpsController::class, 'show'])->whereNumber('eps')->can('view', 'eps')->name('eps.show');
    Route::get('/pacientes/{paciente}/antecedentes', [AntecedenteClinicoController::class, 'index'])->can('viewAny', AntecedenteClinico::class)->name('antecedentes.index');
    Route::post('/pacientes/{paciente}/antecedentes', [AntecedenteClinicoController::class, 'store'])->name('antecedentes.store');
    Route::get('/pacientes/{paciente}/antecedentes/{antecedente}/edit', [AntecedenteClinicoController::class, 'edit'])->whereNumber('antecedente')->can('viewAny', AntecedenteClinico::class)->name('antecedentes.edit');
    Route::match(['put', 'patch'], '/pacientes/{paciente}/antecedentes/{antecedente}', [AntecedenteClinicoController::class, 'update'])->whereNumber('antecedente')->name('antecedentes.update');
    Route::get('/pacientes', [PacienteController::class, 'index'])->name('pacientes.index');
    Route::get('/pacientes/buscar', [PacienteController::class, 'search'])->name('pacientes.search');
    Route::get('/pacientes/create', [PacienteController::class, 'create'])->can('create', Paciente::class)->name('pacientes.create');
    Route::post('/pacientes', [PacienteController::class, 'store'])->name('pacientes.store');
    Route::get('/pacientes/{paciente}/edit', [PacienteController::class, 'edit'])->can('update', 'paciente')->name('pacientes.edit');
    Route::match(['put', 'patch'], '/pacientes/{paciente}', [PacienteController::class, 'update'])->name('pacientes.update');
    Route::get('/pacientes/{paciente}/estado', [PacienteStateController::class, 'show'])->can('changeState', 'paciente')->name('pacientes.state');
    Route::patch('/pacientes/{paciente}/inactivar', [PacienteStateController::class, 'inactivate'])->name('pacientes.inactivate');
    Route::patch('/pacientes/{paciente}/reactivar', [PacienteStateController::class, 'reactivate'])->name('pacientes.reactivate');
    Route::get('/pacientes/{paciente}/historia-clinica', HistoriaClinicaController::class)->whereNumber('paciente')
        ->can('viewAny', HistoriaClinica::class)->middleware('cache.headers:no_store;private')->name('pacientes.historia.show');
    Route::prefix('/pacientes/{paciente}/historial-consultas')->name('pacientes.historial.')
        ->whereNumber('paciente')->middleware('cache.headers:no_store;private')->can('viewConsultationHistory', HistoriaClinica::class)
        ->group(function () {
            Route::get('/', [HistorialConsultasController::class, 'formulario'])->name('formulario');
            Route::get('/resultados', [HistorialConsultasController::class, 'consultar'])->name('resultados');
            Route::get('/atenciones/{atencionId}', [HistorialConsultasController::class, 'detalle'])
                ->whereNumber('atencionId')->can('viewAny', HistoriaClinica::class)->name('detalle');
        });
    Route::name('pacientes.historial-pagos.')->middleware(PreventClinicalResponseCaching::class)->can('consultarHistorialPagos')->group(function () {
        Route::get('/pacientes/historial-pagos', [HistorialPagosPacienteController::class, 'buscar'])->name('buscar');
        Route::get('/pacientes/historial-pagos/buscar', [HistorialPagosPacienteController::class, 'localizar'])->name('localizar');
        Route::get('/pacientes/{pacienteId}/historial-pagos', [HistorialPagosPacienteController::class, 'formulario'])->whereNumber('pacienteId')->name('formulario');
        Route::get('/pacientes/{pacienteId}/historial-pagos/resultados', [HistorialPagosPacienteController::class, 'consultar'])->whereNumber('pacienteId')->name('resultados');
    });
    Route::get('/pacientes/{paciente}', [PacienteController::class, 'show'])->can('view', 'paciente')->name('pacientes.show');
    Route::get('/usuarios', [UserController::class, 'index'])->can('viewAny', User::class)->name('usuarios.index');
    Route::get('/usuarios/create', [UserController::class, 'create'])->can('create', User::class)->name('usuarios.create');
    Route::post('/usuarios', [UserController::class, 'store'])->name('usuarios.store');
    Route::get('/usuarios/{user}', [UserController::class, 'show'])->can('view', 'user')->name('usuarios.show');
    Route::get('/usuarios/{user}/edit', [UserController::class, 'edit'])->can('update', 'user')->name('usuarios.edit');
    Route::match(['put', 'patch'], '/usuarios/{user}', [UserController::class, 'update'])->name('usuarios.update');
    Route::post('/usuarios/{user}/perfil-medico', [UserController::class, 'storeMedicoProfile'])->name('usuarios.medico.store');
    Route::patch('/usuarios/{user}/inactivar', [UserController::class, 'inactivate'])->name('usuarios.inactivate');
    Route::patch('/usuarios/{user}/activar', [UserController::class, 'activate'])->name('usuarios.activate');
    Route::patch('/usuarios/{user}/rol', [UserController::class, 'assignRole'])->name('usuarios.assign-role');
    Route::prefix('roles')->name('roles.')->middleware(PreventClinicalResponseCaching::class)->group(function (): void {
        Route::get('/', [RolController::class, 'index'])->can('viewAny', Rol::class)->name('index');
        Route::get('/create', [RolController::class, 'create'])->can('create', Rol::class)->name('create');
        Route::post('/', [RolController::class, 'store'])->can('create', Rol::class)->name('store');
        Route::get('/{rol}/edit', [RolController::class, 'edit'])->whereNumber('rol')->can('update', 'rol')->name('edit');
        Route::match(['put', 'patch'], '/{rol}', [RolController::class, 'update'])->whereNumber('rol')->can('update', 'rol')->name('update');
        Route::delete('/{rol}', [RolController::class, 'destroy'])->whereNumber('rol')->can('delete', 'rol')->name('destroy');
    });
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});
require __DIR__.'/auth.php';
