<?php

use App\Http\Controllers\authController;
use App\Http\Controllers\mobile;
use Illuminate\Support\Facades\Route;

// Sesión del usuario actual
Route::post('auth/logout', [authController::class,'logout'])                                  ->name('web.sesion.logout');
Route::get('me', [authController::class,'me'])->middleware('throttle:60,1')                   ->name('web.sesion.perfil.actual');

// App móvil
Route::post('app/logout', [mobile\authController::class,'logout'])                            ->name('mobile.sesion.logout');
