<?php

use App\Http\Controllers\emailCampaignController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Webhook de Stripe (la firma la valida el controlador de Cashier); fuera de CSRF en bootstrap/app.php
Route::post('stripe/webhook', [\Laravel\Cashier\Http\Controllers\WebhookController::class, 'handleWebhook'])->name('cashier.webhook');

// Correos masivos: baja con enlace firmado (GET desde el correo, POST de un clic de Gmail/Outlook)
Route::get('correo/baja/{user}', [emailCampaignController::class, 'unsubscribe'])->middleware('signed')->name('correo.baja');
Route::post('correo/baja/{user}', [emailCampaignController::class, 'unsubscribeOneClick'])->middleware('signed')->name('correo.baja.clic');
Route::get('correo/img/{file}', [emailCampaignController::class, 'showAsset'])->where('file', '[A-Za-z0-9-]+\.(jpg|jpeg|png|gif|webp)')->name('correo.imagen');
// Imágenes del editor visual: solo el Super Admin
Route::post('correo/img', [emailCampaignController::class, 'uploadAsset'])->middleware(['auth:super_admin', 'throttle:30,1'])->name('correo.imagen.subir');
