<?php

use App\Http\Controllers\areaController;
use Illuminate\Support\Facades\Route;

// Áreas (index, store, update, destroy) y sus gerentes
Route::middleware('can:organization.manage')->group(function(){
    Route::apiResource('areas', areaController::class)->except('show')                 ->names('web.organizacion.areas');
    Route::put('areas/{area}/managers', [areaController::class,'syncManagers'])        ->name('web.organizacion.areas.gerentes');
});
