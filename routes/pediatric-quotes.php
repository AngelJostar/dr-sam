<?php

use App\Http\Controllers\PediatricIcu\QuotesController;
use Illuminate\Support\Facades\Route;

Route::prefix('uci-pediatrica/cotizaciones')->name('pediatric-icu.')->controller(QuotesController::class)->group(function (): void {
    Route::get('/', 'index')->name('quotes');
    Route::get('/estado', 'status')->name('quotes.status');
    Route::get('/nueva', 'create')->name('quotes.create');
    Route::post('/desglose', 'preview')->middleware('throttle:30,1')->name('quotes.preview');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('quotes.store');
    Route::prefix('{quote}')->whereNumber('quote')->name('quotes.')->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('/adjunto', 'download')->name('download');
        Route::post('/adjunto', 'attach')->middleware('throttle:10,1')->name('attach');
        Route::patch('/importe', 'price')->middleware('throttle:30,1')->name('price');
        Route::post('/mezclaspro', 'sendToCbta')->middleware('throttle:15,1')->name('cbta');
        Route::patch('/decision', 'decide')->middleware('throttle:30,1')->name('decide');
    });
});
