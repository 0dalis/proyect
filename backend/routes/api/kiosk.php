<?php

use App\Http\Controllers\kioskController;
use App\Http\Controllers\mobile;
use Illuminate\Support\Facades\Route;

// Alta y administración de kioskos desde el panel (index, store, update, destroy); la pantalla usa kioskTerminal.php
Route::middleware(['can:kiosks.manage', 'module:kiosks'])->group(function(){
    Route::apiResource('kiosks', kioskController::class)->except('show')                    ->names('web.kioskos.kiosks');
    Route::post('kiosks/{kiosk}/token', [kioskController::class,'regenerateToken'])          ->name('web.kioskos.kiosks.codigo');
});

// App móvil en modo kiosko: el admin checa a otros con su credencial QR o número + PIN
Route::post('app/kiosk/punch', [mobile\kioskController::class,'punch'])->middleware(['can:kiosk.operate', 'module:kiosks', 'throttle:60,1']) ->name('mobile.kiosko.checar');
