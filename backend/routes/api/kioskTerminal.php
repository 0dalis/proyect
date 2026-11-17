<?php

use App\Http\Controllers\kioskTerminalController;
use Illuminate\Support\Facades\Route;

// Pantalla del kiosko (tableta o PC de la entrada): se autentica con el encabezado X-Kiosk-Token
Route::prefix('kiosk')->group(function(){
    Route::get('me', [kioskTerminalController::class,'show'])                     ->name('web.kiosko.info');
    Route::post('punch', [kioskTerminalController::class,'punch'])                ->name('web.kiosko.checar');
    // Consulta de asistencia para quien no tiene la app
    Route::post('my-attendance', [kioskTerminalController::class,'myAttendance']) ->name('web.kiosko.mi-asistencia');
    Route::get('news', [kioskTerminalController::class,'news'])                   ->name('web.kiosko.noticias');
});
