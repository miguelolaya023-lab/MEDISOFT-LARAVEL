<?php

use App\Http\Controllers\AnulacionRecaudoController;
use App\Http\Controllers\ComprobanteCuotaController;
use App\Http\Controllers\ConsultaRecaudoController;
use Illuminate\Support\Facades\Route;

Route::prefix('cuotas/comprobantes')->name('recaudos.comprobantes.')->can('emitirComprobanteCuota')->group(function () {
    Route::get('/', [ComprobanteCuotaController::class, 'index'])->name('index');
    Route::get('/buscar', [ComprobanteCuotaController::class, 'buscar'])->name('buscar');
});

Route::get('cuotas/consulta-recaudos', ConsultaRecaudoController::class)->can('consultarRecaudos')->name('recaudos.consultas.index');

Route::prefix('cuotas/anulaciones')->name('recaudos.anulaciones.')->can('anularRecaudo')->group(function () {
    Route::get('/', [AnulacionRecaudoController::class, 'index'])->name('index');
    Route::get('/buscar', [AnulacionRecaudoController::class, 'buscar'])->name('buscar');
    Route::post('/', [AnulacionRecaudoController::class, 'anular'])->name('anular');
});
