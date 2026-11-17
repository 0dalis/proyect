<?php

use App\Http\Controllers\panelNotificationController;
use Illuminate\Support\Facades\Route;

// Campana del panel: cualquier usuario; cada quien solo ve las suyas
Route::prefix('panel-notifications')->group(function(){
    Route::get('/', [panelNotificationController::class,'index'])                                                ->name('web.notificaciones.index');
    Route::get('unread', [panelNotificationController::class,'unread'])->middleware('throttle:120,1')            ->name('web.notificaciones.sin-leer');
    Route::post('read-all', [panelNotificationController::class,'markAllRead'])                                  ->name('web.notificaciones.leer-todas');
    Route::post('{notification}/read', [panelNotificationController::class,'markRead'])->whereNumber('notification') ->name('web.notificaciones.leer');
});
