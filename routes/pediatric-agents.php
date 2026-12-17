<?php

use App\Http\Controllers\PediatricIcu\AgentController;
use Illuminate\Support\Facades\Route;

Route::prefix('uci-pediatrica/agentes')->name('pediatric-icu.')->controller(AgentController::class)->group(function (): void {
    Route::get('/', 'index')->name('agents');
    Route::post('/ejecutar', 'run')->middleware('throttle:10,1')->name('agents.run');
    Route::post('/configurar', 'configure')->middleware('throttle:20,1')->name('agents.configure');
});
