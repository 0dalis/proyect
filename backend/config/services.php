<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Google reCAPTCHA v3 (invisible). Sin claves, la verificación se omite
    // (solo en local y pruebas; en producción debe configurarse).
    // "Continuar con Google" en el login del panel (solo cuentas que ya existen). Basta el ID de cliente OAuth
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
        // 0.0 = bot seguro, 1.0 = persona. Google recomienda 0.5 para empezar.
        'min_score' => (float) env('RECAPTCHA_MIN_SCORE', 0.5),
    ],

    // Push de la app móvil (FCM HTTP v1): ruta al JSON de la cuenta de servicio
    // de Firebase. Sin él no se envían push; la campana de la app sigue igual.
    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
    ],

];
