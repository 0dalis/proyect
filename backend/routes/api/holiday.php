<?php

use App\Http\Controllers\holidayController;
use App\Http\Controllers\homeOfficeController;
use Illuminate\Support\Facades\Route;

// Consultar: cualquier usuario (el empleado los ve al pedir vacaciones)
Route::get('holidays', [holidayController::class,'index'])                                ->name('web.organizacion.festivos.index');

Route::middleware('can:organization.manage')->group(function(){
    Route::post('holidays', [holidayController::class,'store'])                           ->name('web.organizacion.festivos.store');
    Route::post('holidays/official', [holidayController::class,'loadOfficial'])           ->name('web.organizacion.festivos.oficiales');
    Route::delete('holidays/{holiday}', [holidayController::class,'destroy'])             ->name('web.organizacion.festivos.destroy');
    // Días especiales: toda la empresa (u oficinas) en casa, o remotos a la oficina
    Route::get('company-days', [homeOfficeController::class,'index'])                     ->name('web.organizacion.dias-especiales.index');
    Route::post('company-days', [homeOfficeController::class,'store'])                    ->name('web.organizacion.dias-especiales.store');
    Route::delete('company-days/{companyDay}', [homeOfficeController::class,'destroy'])   ->name('web.organizacion.dias-especiales.destroy');
});
