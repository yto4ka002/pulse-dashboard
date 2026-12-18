<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::controller(TeamController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/login', 'login')->middleware('throttle:10,1');
    Route::get('/callback', 'callback')->middleware('throttle:10,1');
    Route::post('/refresh', 'refresh')->middleware('throttle:2,1,refresh');
    Route::post('/logout', 'logout');
});
Route::get('/export', ExportController::class);
