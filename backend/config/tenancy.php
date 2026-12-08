<?php

return [

    /*
    | Prefijo de todas las bases de datos de empresas.
    | basic   -> {prefix}pool_basic   (Free y Básico comparten)
    | plus    -> {prefix}pool_plus    (solo empresas Plus)
    | premium -> {prefix}tenant_{id}  (BD dedicada)
    */
    'database_prefix' => env('TENANT_DB_PREFIX', 'asist_'),

    'migrations_path' => 'database/migrations/tenant',

    /*
    | Las empresas que suben a Premium pasan a su base dedicada en una ventana
    | programada (companies:move-to-dedicated), no en el momento del cambio.
    | Día: 0 = domingo ... 6 = sábado. Hora en la zona indicada.
    */
    'move_window' => [
        'day' => (int) env('TENANT_MOVE_DAY', 6),
        'time' => env('TENANT_MOVE_TIME', '02:00'),
        'timezone' => env('TENANT_MOVE_TIMEZONE', 'America/Mexico_City'),
    ],

    // Segundos de espera tras marcar "migrando", para que terminen las
    // peticiones que ya estaban en curso antes de empezar a copiar.
    'move_grace_seconds' => (int) env('TENANT_MOVE_GRACE_SECONDS', 5),

    // Meses de bitácora en la tabla por nivel de base; lo anterior pasa a CSV (activity:archive)
    'activity_retention_months' => [
        'basic' => 12,
        'plus' => 12,
        'premium' => 24,
    ],

    // Checadas repetidas dentro de este lapso se ignoran
    'duplicate_punch_minutes' => 5,

    'geofence' => [
        'min_radius' => 10,
        'max_radius' => 100,
    ],

    'default_trial_days' => 14,

    // El tiempo extra se cuenta en bloques completos (30 min): quedarse 10
    // minutos de más no genera tiempo extra.
    'overtime_block_minutes' => 30,

];
