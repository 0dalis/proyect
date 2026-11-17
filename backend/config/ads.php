<?php

// Publicidad en la app de los empleados de empresas en plan Free (Google AdMob)
return [
    // Plan que muestra anuncios
    'plan_slug' => 'free',

    // Días sin anuncios al ver completo un anuncio recompensado
    'reward_days' => (int) env('ADS_REWARD_DAYS', 2),
];
