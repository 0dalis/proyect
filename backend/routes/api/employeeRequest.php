<?php

use App\Http\Controllers\employeeRequestController;
use Illuminate\Support\Facades\Route;

// Consultar y crear: cualquier usuario ligado a un empleado; revisar: el controlador valida tipo y equipo
Route::get('requests', [employeeRequestController::class,'index'])                                                 ->name('web.solicitudes.index');
Route::post('requests', [employeeRequestController::class,'store'])->middleware('throttle:20,1')                   ->name('web.solicitudes.store');
Route::get('requests/{employeeRequest}/attachment', [employeeRequestController::class,'attachment'])                ->name('web.solicitudes.adjunto');
Route::post('requests/{employeeRequest}/review', [employeeRequestController::class,'review'])->middleware('can:review-requests') ->name('web.solicitudes.revisar');
