<?php

use App\Http\Controllers\PediatricIcu\PediatricIcuAccessController;
use Illuminate\Support\Facades\Route;

Route::get('/superadmin/uci-pediatrica/accesos', [PediatricIcuAccessController::class, 'index'])
    ->name('superadmin.pediatric-icu.access');
Route::post('/superadmin/uci-pediatrica/accesos', [PediatricIcuAccessController::class, 'store'])
    ->name('superadmin.pediatric-icu.access.store');
