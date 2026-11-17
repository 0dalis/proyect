<?php

use App\Http\Controllers\bonusRuleController;
use Illuminate\Support\Facades\Route;

// Bonos: permiso, plan con nómina y módulo activo (index, store, update, destroy)
Route::middleware(['can:bonuses.manage', 'module:bonuses'])->group(function(){
    Route::apiResource('bonus-rules', bonusRuleController::class)->except('show')                 ->names('web.nomina.bonus-rules');
});

// "Mi mes": cualquier usuario ve cómo va en sus bonos (solo los visibles para empleados)
Route::get('me/bonus-progress', [bonusRuleController::class,'progress'])->middleware('module:bonuses') ->name('web.sesion.perfil.bonos');
