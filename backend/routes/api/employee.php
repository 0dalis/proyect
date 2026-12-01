<?php

use App\Http\Controllers\employeeBulkController;
use App\Http\Controllers\employeeController;
use App\Http\Controllers\employeeProfileController;
use Illuminate\Support\Facades\Route;

// Ver: el gerente solo ve sus áreas (lo valida el controlador)
Route::middleware('can:employees.view')->group(function(){
    Route::get('employees', [employeeController::class,'index'])                                       ->name('web.empleados.index');
    // {employee} es un token cifrado (base64url); se excluyen las palabras fijas de otras rutas
    Route::get('employees/{employee}', [employeeController::class,'show'])
        ->where('employee', '(?!setup|import|organize)[A-Za-z0-9_=-]+')                                ->name('web.empleados.show');
    Route::get('employees/{employee}/stats', [employeeProfileController::class,'stats'])               ->name('web.empleados.estadisticas');
    // El reporte viaja por POST para poder traer la captura del calendario
    Route::post('employees/{employee}/report.pdf', [employeeProfileController::class,'report'])        ->name('web.empleados.reporte');
    // Foto del empleado (ficha y credencial); lo protege el controlador
    Route::get('employees/{employee}/photo', [employeeController::class,'photo'])                      ->name('web.empleados.foto.ver');
    // Histórico por empleado: además debe ser visible para quien consulta
    Route::get('employees/{employee}/activity', [employeeProfileController::class,'activity'])         ->name('web.historico.empleado');
});

// Editar (incluye el interruptor "Acceso a la app")
Route::middleware('can:employees.manage')->group(function(){
    // Carga masiva: importar (nombre, apellidos, sueldo) y luego organizar
    Route::post('employees/import', [employeeBulkController::class,'import'])->middleware('throttle:10,1')                          ->name('web.empleados.importar');
    Route::get('employees/setup', [employeeBulkController::class,'pending'])                                                       ->name('web.empleados.sin-organizar');
    Route::post('employees/organize', [employeeBulkController::class,'organize'])                                                  ->name('web.empleados.organizar');
    Route::post('employees', [employeeController::class,'store'])                                                                  ->name('web.empleados.store');
    Route::put('employees/{employee}', [employeeController::class,'update'])                                                       ->name('web.empleados.update');
    Route::delete('employees/{employee}', [employeeController::class,'destroy'])                                                   ->name('web.empleados.destroy');
    Route::put('employees/{employee}/app-access', [employeeController::class,'appAccess'])                                         ->name('web.empleados.app.cambiar');
    Route::post('employees/{employee}/app-access/resend', [employeeController::class,'resendAccess'])->middleware('throttle:5,1') ->name('web.empleados.app.reenviar');
    Route::post('employees/{employee}/remote-periods', [employeeController::class,'storeRemotePeriod'])                            ->name('web.empleados.home-office.store');
    Route::delete('employees/{employee}/remote-periods/{period}', [employeeController::class,'destroyRemotePeriod'])               ->name('web.empleados.home-office.destroy');
    Route::post('employees/{employee}/photo', [employeeController::class,'updatePhoto'])->middleware('throttle:20,1')              ->name('web.empleados.foto.guardar');
    Route::delete('employees/{employee}/photo', [employeeController::class,'destroyPhoto'])                                        ->name('web.empleados.foto.quitar');
});

// Credenciales
Route::middleware('can:kiosks.manage')->group(function(){
    Route::post('employees/{employee}/badge', [employeeController::class,'reissueBadge'])      ->name('web.empleados.credencial.reemitir');
    Route::get('employees/{employee}/badge.pdf', [employeeController::class,'badge'])          ->name('web.empleados.credencial.pdf');
    Route::post('employees/{employee}/badge.pdf', [employeeController::class,'badgeCapture'])  ->name('web.empleados.credencial.capturar');
    Route::post('badges.pdf', [employeeController::class,'badges'])                            ->name('web.empleados.credenciales.pdf');
    Route::get('badges/{token}', [employeeController::class,'badgesStatus'])->whereUuid('token')        ->name('web.empleados.credenciales.estado');
    Route::get('badges/{token}/download', [employeeController::class,'badgesDownload'])->whereUuid('token') ->name('web.empleados.credenciales.descargar');
});
