<?php

use App\Http\Controllers\TramiteCobroEpsController;
use Illuminate\Support\Facades\Route;

Route::prefix('tramites-eps')->name('tramites-eps.')->controller(TramiteCobroEpsController::class)->group(function (): void {
    Route::prefix('crear')->name('creacion.')->can('crearTramiteEps')->group(function (): void {
        Route::get('/', 'atenciones')->name('index');
        Route::get('/{atencionId}', 'atencion')->where('atencionId', '[1-9][0-9]{0,17}')->name('show');
        Route::post('/{atencionId}', 'crear')->where('atencionId', '[1-9][0-9]{0,17}')->name('store');
    });

    foreach ([
        'soportes' => ['adjuntarSoporteEps', 'adjuntar'],
        'radicaciones' => ['radicarTramiteEps', 'radicar'],
        'estados' => ['actualizarEstadoTramiteEps', 'actualizar'],
    ] as $modulo => [$permiso, $accion]) {
        Route::prefix($modulo)->name($modulo.'.')->can($permiso)->group(function () use ($accion): void {
            Route::get('/', 'buscar')->name('index');
            Route::get('/{tramiteId}', 'mostrar')->where('tramiteId', '[1-9][0-9]{0,17}')->name('show');
            Route::post('/{tramiteId}', $accion)->where('tramiteId', '[1-9][0-9]{0,17}')->name('store');
        });
    }
    Route::get('/soportes/{tramiteId}/descargas/{soporteId}', 'descargar')->can('adjuntarSoporteEps')
        ->where(['tramiteId' => '[1-9][0-9]{0,17}', 'soporteId' => '[1-9][0-9]{0,17}'])->name('soportes.download');
});
