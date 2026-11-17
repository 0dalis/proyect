<?php

use App\Http\Controllers\ratingController;
use Illuminate\Support\Facades\Route;

// Opinión sobre AsistControl: solo dueño y administradores
Route::prefix('rating')->middleware('can:admin-or-owner')->group(function(){
    Route::get('/', [ratingController::class,'show'])                               ->name('web.sesion.opinion.ver');
    Route::put('/', [ratingController::class,'store'])->middleware('throttle:10,1') ->name('web.sesion.opinion.guardar');
});
