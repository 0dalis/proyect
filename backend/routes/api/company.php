<?php

use App\Http\Controllers\companyDeletionController;
use App\Http\Controllers\companySettingsController;
use App\Http\Controllers\planSelectionController;
use Illuminate\Support\Facades\Route;

// Modal de bienvenida del dueño (empresa en "onboarding"); mientras no termine, tenant solo deja pasar esto y la sesión
Route::prefix('onboarding')->middleware('can:owner')->group(function(){
    Route::get('/', [planSelectionController::class,'show'])                                        ->name('web.onboarding.estado');
    Route::post('accept', [planSelectionController::class,'accept'])                                ->name('web.onboarding.aceptar');
    Route::post('setup-intent', [planSelectionController::class,'setupIntent'])->middleware('throttle:10,1') ->name('web.onboarding.tarjeta');
    Route::post('subscribe', [planSelectionController::class,'subscribe'])->middleware('throttle:10,1')      ->name('web.onboarding.plan');
    Route::post('coupon', [planSelectionController::class,'coupon'])->middleware('throttle:10,1')            ->name('web.onboarding.cupon');
});

// Configuración: solo el dueño
Route::patch('company/settings', [companySettingsController::class,'update'])->middleware('can:owner')                       ->name('web.empresa.configuracion');
// Logotipo: todos lo ven, solo el dueño lo sube o lo quita
Route::get('company/logo', [companySettingsController::class,'logo'])                                                         ->name('web.empresa.logo.ver');
Route::post('company/logo', [companySettingsController::class,'updateLogo'])->middleware(['can:owner', 'throttle:20,1'])      ->name('web.empresa.logo.guardar');
Route::delete('company/logo', [companySettingsController::class,'destroyLogo'])->middleware('can:owner')                      ->name('web.empresa.logo.quitar');
// Suscripción y consumo del plan: dueño o administrador
Route::get('company/subscription', [companySettingsController::class,'subscription'])->middleware('can:admin-or-owner')       ->name('web.empresa.suscripcion');

// Cambiar de plan y registrar tarjeta: solo el dueño
Route::prefix('company/billing')->middleware('can:owner')->group(function(){
    Route::get('plans', [planSelectionController::class,'show'])                                               ->name('web.empresa.plan.opciones');
    Route::post('setup-intent', [planSelectionController::class,'setupIntent'])->middleware('throttle:10,1')   ->name('web.empresa.plan.tarjeta');
    Route::post('subscribe', [planSelectionController::class,'subscribe'])->middleware('throttle:10,1')        ->name('web.empresa.plan.cambiar');
    Route::post('coupon', [planSelectionController::class,'coupon'])->middleware('throttle:10,1')              ->name('web.empresa.plan.cupon');
    Route::post('cancel', [planSelectionController::class,'cancelRenewal'])->middleware('throttle:5,1')        ->name('web.empresa.plan.cancelar');
    Route::post('resume', [planSelectionController::class,'resumeRenewal'])->middleware('throttle:5,1')        ->name('web.empresa.plan.reactivar');
});

// Eliminar la empresa de AsistControl: solo el dueño
Route::post('company/deletion', [companyDeletionController::class,'store'])->middleware(['can:owner', 'throttle:3,1'])        ->name('web.empresa.eliminar');
