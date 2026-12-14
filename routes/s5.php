<?php

use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\ConsultaTramiteController;
use App\Http\Controllers\InformeController;
use App\Services\ConsultarInformes;
use Illuminate\Support\Facades\Route;

Route::get('tramites-eps/consultar', ConsultaTramiteController::class)->can('consultarTramiteEps')->name('tramites-eps.consulta');
Route::get('tramites-eps/listado', [InformeController::class, 'index'])->defaults('tipo', 'tramites')->can('listarTramitesEps')->name('tramites-eps.listado');

foreach (array_keys(ConsultarInformes::TITULOS) as $tipo) {
    Route::prefix('informes/'.$tipo)->can('informe'.ucfirst($tipo))->group(function () use ($tipo): void {
        Route::get('/exportar/{formato}', [InformeController::class, 'exportar'])->whereIn('formato', ['csv', 'pdf'])->defaults('tipo', $tipo)->can('exportarInformes')->name('informes.'.$tipo.'.exportar');
        Route::get('/', [InformeController::class, 'index'])->defaults('tipo', $tipo)->name('informes.'.$tipo);
    });
}

Route::get('auditoria', AuditoriaController::class)->defaults('tipo', 'auditoria')->can('consultarAuditoria')->name('auditoria.index');
