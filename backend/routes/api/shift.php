<?php

use App\Http\Controllers\shiftController;
use Illuminate\Support\Facades\Route;

// Turnos: index, store, update, destroy
Route::middleware('can:organization.manage')->group(function(){
    Route::apiResource('shifts', shiftController::class)->except('show')     ->names('web.organizacion.shifts');
});
