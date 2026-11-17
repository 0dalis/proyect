<?php

use App\Http\Controllers\dashboardController;
use Illuminate\Support\Facades\Route;

// Tablero de inicio: todos los roles; los datos se limitan a los empleados que cada quien puede ver
Route::get('dashboard', [dashboardController::class,'index']) ->name('web.inicio');
// Gráficas por oficina de la app (dueño y RH)
Route::get('dashboard/offices', [dashboardController::class,'offices']) ->name('mobile.inicio.oficinas');
