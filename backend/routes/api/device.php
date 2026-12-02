<?php

use App\Http\Controllers\deviceController;
use App\Http\Controllers\mobile;
use Illuminate\Support\Facades\Route;

// Ver celulares propios: cualquier usuario (solo ve los suyos)
Route::get('devices', [deviceController::class,'index'])                                    ->name('web.usuarios.celulares.index');

Route::middleware('can:users.manage')->group(function(){
    Route::post('devices/{device}/approve', [deviceController::class,'approve'])            ->name('web.usuarios.celulares.autorizar');
    Route::post('devices/{device}/revoke', [deviceController::class,'revoke'])              ->name('web.usuarios.celulares.revocar');
});

// App móvil: renueva el token de Firebase (el celular y su llave se registran al iniciar sesión)
Route::put('devices/current/push-token', [mobile\deviceController::class,'updatePushToken'])->middleware('throttle:10,1')  ->name('mobile.celulares.push-token');
