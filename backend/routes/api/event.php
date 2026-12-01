<?php

use App\Http\Controllers\eventController;
use Illuminate\Support\Facades\Route;

// App: eventos a los que está invitado y su confirmación
Route::get('my-events', [eventController::class,'mine'])                                          ->name('mobile.eventos.mios');
Route::post('events/{event}/respond', [eventController::class,'respond'])->middleware('throttle:20,1') ->name('mobile.eventos.responder');
// Imagen del evento: la ve cualquiera de la empresa (invitados y RH)
Route::get('events/{event}/image', [eventController::class,'image'])                              ->name('web.eventos.imagen');

Route::middleware(['can:announcements.send', 'module:events'])->group(function(){
    Route::get('events', [eventController::class,'index'])                                        ->name('web.eventos.index');
    Route::post('events', [eventController::class,'store'])->middleware('throttle:20,1')          ->name('web.eventos.store');
    Route::get('events/{event}', [eventController::class,'show'])                                 ->name('web.eventos.show');
    Route::post('events/{event}', [eventController::class,'update'])                              ->name('web.eventos.update');
    Route::delete('events/{event}', [eventController::class,'destroy'])                           ->name('web.eventos.destroy');
});
