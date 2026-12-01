<?php

use App\Http\Controllers\activityController;
use Illuminate\Support\Facades\Route;

// Bitácora general: por defecto solo el dueño; puede darla a administradores
Route::get('activity', [activityController::class,'index'])->middleware(['can:audit.view', 'module:audit']) ->name('web.historico.general');
