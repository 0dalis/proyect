<?php

use App\Http\Controllers\employeeProfileController;
use App\Http\Controllers\homeOfficeController;
use App\Http\Controllers\profileController;
use Illuminate\Support\Facades\Route;

// Perfil del usuario actual: cada quien solo ve y modifica lo suyo
Route::prefix('me')->group(function(){
    Route::get('profile', [profileController::class,'show'])                                                   ->name('web.sesion.perfil.datos');
    Route::put('profile', [profileController::class,'update'])->middleware('throttle:10,1')                    ->name('web.sesion.perfil.datos.guardar');
    Route::post('sessions/close', [profileController::class,'destroyOtherSessions'])->middleware('throttle:6,1')->name('web.sesion.perfil.sesiones.cerrar');
    // App: historial, reporte y home office del propio empleado
    Route::get('stats', [employeeProfileController::class,'myStats'])                                          ->name('web.sesion.perfil.estadisticas');
    Route::post('report.pdf', [employeeProfileController::class,'myReport'])->middleware('throttle:10,1')       ->name('web.sesion.perfil.reporte');
    Route::get('home-office', [homeOfficeController::class,'mine'])                                            ->name('web.sesion.perfil.home-office');
    // Plan Free: vio completo el anuncio recompensado
    Route::post('ad-free', [profileController::class,'adFree'])->middleware('throttle:6,1')                    ->name('mobile.sesion.sin-anuncios');
    Route::get('summary', [profileController::class,'summary'])                                                ->name('web.sesion.perfil.resumen');
    Route::put('password', [profileController::class,'updatePassword'])->middleware('throttle:6,1')           ->name('web.sesion.perfil.password');
    Route::put('pin', [profileController::class,'updatePin'])->middleware('throttle:6,1')                      ->name('web.sesion.perfil.pin');
    // Primer acceso con contraseña temporal: nueva contraseña + PIN de 6 dígitos
    Route::post('first-access', [profileController::class,'firstAccess'])->middleware('throttle:6,1')         ->name('web.sesion.perfil.primer-acceso');
    // Foto de la cuenta (navbar y Mi perfil); el GET entrega los bytes
    Route::get('avatar', [profileController::class,'avatar'])                                                  ->name('web.sesion.perfil.avatar.ver');
    Route::post('avatar', [profileController::class,'updateAvatar'])->middleware('throttle:20,1')              ->name('web.sesion.perfil.avatar.guardar');
    Route::delete('avatar', [profileController::class,'destroyAvatar'])                                        ->name('web.sesion.perfil.avatar.quitar');
});
