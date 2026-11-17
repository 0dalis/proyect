<?php

use App\Http\Controllers\payrollController;
use Illuminate\Support\Facades\Route;

// Pre-nómina y cierre de periodos: permiso, plan con nómina y módulo activo; reabrir solo el dueño
Route::middleware(['can:payroll.manage', 'module:payroll'])->group(function(){
    Route::get('payroll', [payrollController::class,'index'])                                   ->name('web.nomina.prenomina');
    Route::get('payroll/periods', [payrollController::class,'periods'])                         ->name('web.nomina.periodos.index');
    Route::post('payroll/periods', [payrollController::class,'close'])                          ->name('web.nomina.periodos.cerrar');
    Route::get('payroll/periods/{period}', [payrollController::class,'show'])                   ->name('web.nomina.periodos.ver');
    Route::delete('payroll/periods/{period}', [payrollController::class,'reopen'])->middleware('can:owner') ->name('web.nomina.periodos.reabrir');
});
