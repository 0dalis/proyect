<?php

use App\Http\Controllers\officeController;
use Illuminate\Support\Facades\Route;

// Oficinas (geocerca y zona horaria): index, store, show, update, destroy
Route::middleware('can:organization.manage')->group(function(){
    Route::apiResource('offices', officeController::class)                   ->names('web.organizacion.offices');
});
