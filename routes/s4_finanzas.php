<?php

use App\Http\Controllers\AnulacionPagoParticularController;
use App\Http\Controllers\LiquidacionCuotaController;
use App\Http\Controllers\RecaudoCuotaController;
use App\Http\Middleware\PreventClinicalResponseCaching;
use Illuminate\Support\Facades\Route;

Route::middleware(PreventClinicalResponseCaching::class)->group(function (): void {
    Route::prefix('pagos-particulares/anulaciones')->name('pagos-particulares.anulaciones.')->can('anularPagoParticular')->group(function (): void {
        Route::get('/', [AnulacionPagoParticularController::class, 'index'])->name('index');
        Route::get('/buscar', [AnulacionPagoParticularController::class, 'buscar'])->name('buscar');
        Route::post('/', [AnulacionPagoParticularController::class, 'store'])->name('store');
    });
    Route::prefix('cuotas/liquidaciones')->name('cuotas.liquidaciones.')->can('liquidarCuotaModeradora')->group(function (): void {
        Route::get('/', [LiquidacionCuotaController::class, 'index'])->name('index');
        Route::get('/{atencionId}', [LiquidacionCuotaController::class, 'show'])->whereNumber('atencionId')->name('show');
        Route::post('/{atencionId}', [LiquidacionCuotaController::class, 'store'])->whereNumber('atencionId')->name('store');
    });
    Route::prefix('cuotas/recaudos')->name('cuotas.recaudos.')->can('registrarRecaudo')->group(function (): void {
        Route::get('/', [RecaudoCuotaController::class, 'index'])->name('index');
        Route::get('/{liquidacionId}', [RecaudoCuotaController::class, 'show'])->whereNumber('liquidacionId')->name('show');
        Route::post('/{liquidacionId}', [RecaudoCuotaController::class, 'store'])->whereNumber('liquidacionId')->name('store');
        Route::get('/{liquidacionId}/resultado/{recaudoId}', [RecaudoCuotaController::class, 'resultado'])->whereNumber(['liquidacionId', 'recaudoId'])->name('resultado');
    });
});
