<?php

use App\Http\Controllers\reportController;
use App\Http\Controllers\scheduledReportController;
use Illuminate\Support\Facades\Route;

// Reportes de asistencia (y su exportación a CSV)
Route::get('reports/attendance', [reportController::class,'attendance'])->middleware(['can:reports.view', 'module:reports']) ->name('web.reportes.asistencia');

// Reportes programados por correo (Plus y Premium): dueño o administradores con permiso de reportes
Route::prefix('reports/scheduled')->middleware(['can:admin-or-owner', 'can:reports.view', 'module:scheduled_reports'])->group(function(){
    Route::get('/', [scheduledReportController::class,'index'])                                              ->name('web.reportes.programados.index');
    Route::post('/', [scheduledReportController::class,'store'])                                             ->name('web.reportes.programados.store');
    Route::put('{id}', [scheduledReportController::class,'update'])->whereNumber('id')                       ->name('web.reportes.programados.update');
    Route::delete('{id}', [scheduledReportController::class,'destroy'])->whereNumber('id')                   ->name('web.reportes.programados.destroy');
    Route::post('{id}/toggle', [scheduledReportController::class,'toggle'])->whereNumber('id')               ->name('web.reportes.programados.pausar');
    Route::post('{id}/send', [scheduledReportController::class,'sendNow'])->whereNumber('id')->middleware('throttle:10,1') ->name('web.reportes.programados.enviar');
    Route::post('{id}/test', [scheduledReportController::class,'test'])->whereNumber('id')->middleware('throttle:10,1')    ->name('web.reportes.programados.prueba');
});
