<?php

namespace App\Http\Controllers;

use App\Traits\functions;

// Claves públicas que Angular necesita (viven en el .env). Nunca incluye secretos.
class publicConfigController extends Controller{
    use functions;

    public function index(){
        return response()->json([
            'recaptcha_site_key' => $this->recaptchaSiteKey(),
            'google_client_id' => config('services.google.client_id') ?: null,
            'support_email' => config('legal.support_email'),
            'legal_version' => config('legal.version'),
            'whatsapp_number' => preg_replace('/\D+/', '', (string) config('legal.whatsapp_number')) ?: null,
        ]);
    }
}
