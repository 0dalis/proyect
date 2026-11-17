<?php

use App\Http\Controllers\userAccessController;
use Illuminate\Support\Facades\Route;

// Acceso de usuarios
Route::middleware('can:users.manage')->group(function(){
    Route::get('users', [userAccessController::class,'index'])                          ->name('web.usuarios.index');
    Route::patch('users/{user}/access', [userAccessController::class,'updateAccess'])   ->name('web.usuarios.acceso');
});

// Asignar roles: el controlador impide tocar al dueño y que un admin nombre o quite admins
Route::put('users/{user}/roles', [userAccessController::class,'updateRoles'])->middleware('can:roles.assign') ->name('web.usuarios.roles.asignar');
