<?php

use App\Http\Controllers\reportController;
use Illuminate\Support\Facades\Route;

// Reportes de asistencia (y su exportación a CSV)
Route::get('reports/attendance', [reportController::class,'attendance'])->middleware('can:reports.view') ->name('web.reportes.asistencia');
