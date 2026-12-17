<?php

use App\Http\Controllers\PediatricIcu\ToolsController;
use Illuminate\Support\Facades\Route;

Route::prefix('uci-pediatrica/herramientas')->name('pediatric-icu.')->controller(ToolsController::class)->group(function (): void {
    Route::get('/', 'index')->name('tools');
    Route::get('/documento/{statement}/{payment?}', 'document')->whereNumber(['statement', 'payment'])->name('tools.document');

    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('/conciliaciones', 'submit')->name('tools.submit');
        Route::post('/conciliaciones/{statement}', 'review')->whereNumber('statement')->name('tools.review');
        Route::post('/facturas/{statement}', 'invoice')->whereNumber('statement')->name('tools.invoice');
        Route::post('/facturas/{statement}/pagos', 'report')->whereNumber('statement')->name('tools.report');
        Route::post('/facturas/{statement}/pagos/{payment}', 'validatePayment')->whereNumber(['statement', 'payment'])->name('tools.validate');
    });
});
