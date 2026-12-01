<?php

use Illuminate\Support\Facades\Route;

/*
| Todo queda bajo /api; un archivo por modelo en routes/api/. Nombres: web.* (Angular) y mobile.* (Flutter).
| Se usa require y no require_once: en las pruebas la app arranca varias veces en el mismo proceso
| y require_once dejaría las rutas sin registrar desde la segunda.
*/

// Sin sesión: landing, registro, login (panel y app), enlaces de correo
require __DIR__."/api/publico.php";

// Pantalla del kiosko: token del dispositivo, no de usuario
Route::middleware(['kiosk', 'module:kiosks', 'throttle:120,1'])->group(function(){
    require __DIR__."/api/kioskTerminal.php";
});

// Con sesión: auth:sanctum (cookie o token), tenant (BD de la empresa y bloqueos), seats (límite del plan)
Route::middleware(['auth:sanctum', 'tenant', 'seats'])->group(function(){
    require __DIR__."/api/auth.php";
    require __DIR__."/api/profile.php";
    require __DIR__."/api/rating.php";
    require __DIR__."/api/company.php";
    require __DIR__."/api/dashboard.php";
    require __DIR__."/api/employee.php";
    require __DIR__."/api/activity.php";
    require __DIR__."/api/attendance.php";
    require __DIR__."/api/employeeRequest.php";
    require __DIR__."/api/announcement.php";
    require __DIR__."/api/event.php";
    require __DIR__."/api/panelNotification.php";
    require __DIR__."/api/report.php";
    require __DIR__."/api/payroll.php";
    require __DIR__."/api/bonusRule.php";
    require __DIR__."/api/office.php";
    require __DIR__."/api/shift.php";
    require __DIR__."/api/area.php";
    require __DIR__."/api/holiday.php";
    require __DIR__."/api/user.php";
    require __DIR__."/api/role.php";
    require __DIR__."/api/device.php";
    require __DIR__."/api/kiosk.php";
});
