<?php

use App\Http\Controllers\PediatricIcu\InteractionController;
use App\Http\Controllers\PediatricIcu\OrderController;
use App\Http\Controllers\PediatricIcu\PatientController;
use App\Http\Controllers\PediatricIcu\ServiceRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('uci-pediatrica')->middleware('cache.headers:private;no_store')->name('pediatric-icu.')->group(function (): void {
    Route::get('/', [OrderController::class, 'index'])->name('dashboard');
    Route::get('/estado-del-tablero', [OrderController::class, 'boardStatus'])->name('board-status');
    Route::get('/exportar', [OrderController::class, 'export'])->name('export');
    Route::get('/servicios/nueva', [ServiceRequestController::class, 'create'])->name('service.create');
    Route::post('/servicios', [ServiceRequestController::class, 'store'])->middleware('throttle:20,1')->name('service.store');
    Route::get('/servicios/{order}', [ServiceRequestController::class, 'show'])->whereNumber('order')->name('service.show');
    Route::get('/pacientes', [PatientController::class, 'index'])->name('patients');
    Route::post('/pacientes', [PatientController::class, 'store'])->middleware('throttle:30,1')->name('patients.store');
    Route::get('/nueva', [OrderController::class, 'create'])->name('create');
    Route::post('/solicitudes', [OrderController::class, 'store'])->middleware('throttle:20,1')->name('store');
    Route::get('/solicitudes/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
    Route::post('/solicitudes/{order}/mensajes', [InteractionController::class, 'message'])->middleware('throttle:60,1')->name('message');
    Route::post('/solicitudes/{order}/ajustes/{interaction}', [InteractionController::class, 'resolve'])->middleware('throttle:30,1')->name('resolve');
    Route::post('/solicitudes/{order}/ajustes/{interaction}/aplicar', [InteractionController::class, 'apply'])->middleware('throttle:20,1')->name('apply');
    Route::post('/solicitudes/{order}/cancelar', [InteractionController::class, 'cancel'])->middleware('throttle:20,1')->name('cancel');
});
