<?php

use App\Http\Controllers\attendanceController;
use App\Http\Controllers\mobile;
use Illuminate\Support\Facades\Route;

// Consultar: cualquier usuario; cada quien ve solo los empleados que le corresponden
Route::get('attendance', [attendanceController::class,'index'])                         ->name('web.asistencia.index');
Route::get('attendance/{record}/photo', [attendanceController::class,'photo'])            ->name('web.asistencia.foto');

// Registro manual y justificar
Route::middleware('can:attendance.manage')->group(function(){
    Route::post('attendance/manual', [attendanceController::class,'storeManual'])       ->name('web.asistencia.manual');
    Route::patch('attendance/{record}/justify', [attendanceController::class,'justify']) ->name('web.asistencia.justificar');
    Route::patch('attendance/{record}', [attendanceController::class,'update'])           ->name('web.asistencia.corregir');
    Route::delete('attendance/{record}', [attendanceController::class,'destroy'])         ->name('web.asistencia.eliminar');
    Route::post('attendance/justify-day', [attendanceController::class,'justifyDay'])     ->name('web.asistencia.justificar-dia');
    Route::delete('attendance/justify-day/{employeeRequest}', [attendanceController::class,'unjustifyDay']) ->name('web.asistencia.quitar-justificacion-dia');
});

// App móvil: checada con huella / Face ID (firma) o PIN validando la geocerca, y foto opcional (mismo client_uuid)
Route::post('attendance/punch', [mobile\attendanceController::class,'punch'])->middleware('throttle:20,1') ->name('mobile.checar');
Route::post('attendance/photo', [mobile\attendanceController::class,'photo'])->middleware('throttle:20,1') ->name('mobile.foto');
