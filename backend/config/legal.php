<?php

return [

    // Versión vigente de términos, privacidad y cookies. Súbela al cambiarlos.
    'version' => '2026-12',

    // Producto y empresa responsable (proveedor que lo diseña y da soporte)
    'product' => 'AsistControl',
    // Marca del proveedor y su sitio (pie de los correos): PROVIDER_NAME / PROVIDER_URL en .env
    'provider' => env('PROVIDER_NAME', 'JALY SYSTEM'),
    'provider_url' => env('PROVIDER_URL', 'https://jaly-system.com'),

    // Correo de soporte (aparece en los avisos de baja y exportación de datos)
    'support_email' => env('SUPPORT_EMAIL', 'soporte@asistcontrol.mx'),

    // WhatsApp de ventas para la landing, con lada del país (ej. 5215512345678).
    // Vacío = la landing solo muestra el formulario de contacto.
    'whatsapp_number' => env('WHATSAPP_NUMBER'),

];
