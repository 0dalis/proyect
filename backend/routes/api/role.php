<?php

use App\Http\Controllers\rolePermissionController;
use Illuminate\Support\Facades\Route;

// Ver roles: roles.assign; editar permisos de los roles: solo el dueño
Route::get('roles', [rolePermissionController::class,'index'])->middleware('can:roles.assign')                ->name('web.usuarios.roles.index');
Route::put('roles/{role}/permissions', [rolePermissionController::class,'update'])->middleware('can:owner')   ->name('web.usuarios.roles.permisos');
