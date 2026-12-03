<?php

use App\Http\Controllers\authController;
use App\Http\Controllers\companyDeletionController;
use App\Http\Controllers\contactRequestController;
use App\Http\Controllers\emailVerificationController;
use App\Http\Controllers\feedbackController;
use App\Http\Controllers\mobile;
use App\Http\Controllers\passwordResetController;
use App\Http\Controllers\planController;
use App\Http\Controllers\publicConfigController;
use App\Http\Controllers\ratingController;
use Illuminate\Support\Facades\Route;

// Sin sesión y con límite de intentos; registro, login y confirmación de cuenta validan reCAPTCHA v3
Route::get('config', [publicConfigController::class,'index'])->middleware('throttle:60,1')                   ->name('web.publico.configuracion');
Route::get('plans', [planController::class,'index'])->middleware('throttle:60,1')                            ->name('web.publico.planes.index');
// Opiniones que el Super Admin eligió mostrar en la landing
Route::get('testimonials', [ratingController::class,'testimonials'])->middleware('throttle:60,1')             ->name('web.publico.opiniones');
// Formulario "¿Tienes dudas?" de la landing
Route::post('contact', [contactRequestController::class,'store'])->middleware('throttle:5,1')                 ->name('web.publico.contacto');

Route::prefix('auth')->group(function(){
    Route::post('register', [authController::class,'register'])->middleware('throttle:5,1')                   ->name('web.publico.auth.register');
    Route::post('login', [authController::class,'login'])->middleware('throttle:10,1')                        ->name('web.publico.auth.login');
    Route::post('login/google', [authController::class,'loginWithGoogle'])->middleware('throttle:10,1')        ->name('web.publico.auth.login.google');
    Route::post('email/resend', [authController::class,'resendVerification'])->middleware('throttle:3,1')     ->name('web.publico.auth.resend');
    // Olvidé mi contraseña (panel y app)
    Route::post('password/forgot', [passwordResetController::class,'forgot'])->middleware('throttle:5,1')     ->name('web.publico.password.forgot');
    Route::post('password/reset', [passwordResetController::class,'reset'])->middleware('throttle:10,1')      ->name('web.publico.password.reset');
    // Enlace firmado del correo; el nombre lo usa la URL de verificación
    Route::get('email/verify/{id}/{hash}', [emailVerificationController::class,'show'])->middleware('throttle:20,1')    ->name('web.publico.verification.verify');
    Route::post('email/verify/{id}/{hash}', [emailVerificationController::class,'store'])->middleware('throttle:10,1') ->name('web.publico.verification.confirm');
});

// Baja de empresa: descarga de datos (48 horas) y valoración final
Route::get('exports/{token}', [companyDeletionController::class,'download'])->middleware('throttle:10,1')     ->name('web.publico.exportacion.descargar');
Route::get('feedback/{token}', [feedbackController::class,'show'])->middleware('throttle:20,1')               ->name('web.publico.valoracion.ver');
Route::post('feedback/{token}', [feedbackController::class,'store'])->middleware('throttle:5,1')              ->name('web.publico.valoracion.guardar');

// App móvil: correo + código de empresa + contraseña; registra el celular (máximo 2)
Route::post('app/login', [mobile\authController::class,'login'])->middleware('throttle:10,1')                 ->name('mobile.sesion.login');
