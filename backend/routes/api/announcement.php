<?php

use App\Http\Controllers\announcementController;
use Illuminate\Support\Facades\Route;

// Bandeja y noticias: cualquier usuario (solo recibe lo que le enviaron)
Route::get('notifications', [announcementController::class,'inbox'])                            ->name('web.avisos.bandeja');
Route::get('notifications/{announcement}', [announcementController::class,'showMine'])->whereNumber('announcement') ->name('web.avisos.ver');
Route::post('notifications/{announcement}/read', [announcementController::class,'markRead'])     ->name('web.avisos.leido');
Route::get('news', [announcementController::class,'news'])                                       ->name('web.avisos.noticias');

// Enviar y ver enviados
Route::middleware(['can:announcements.send', 'module:announcements'])->group(function(){
    Route::get('announcements', [announcementController::class,'index'])                                   ->name('web.avisos.index');
    Route::post('announcements', [announcementController::class,'store'])->middleware('throttle:20,1')     ->name('web.avisos.store');
});
