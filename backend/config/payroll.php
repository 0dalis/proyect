<?php

return [

    /*
    | UMA diaria (Unidad de Medida y Actualización). La publica el INEGI cada
    | enero y entra en vigor el 1 de febrero: ACTUALIZA ESTE VALOR CADA AÑO.
    | Se usa solo para avisar cuando los vales de despensa pasan el tope que
    | no integra al salario base de cotización del IMSS (40 % de la UMA
    | diaria, LSS art. 27 fr. VI). No bloquea nada.
    | 117.31 = valor citado para 2026 por una consultora; confírmalo con INEGI.
    */
    'uma_daily' => (float) env('PAYROLL_UMA_DAILY', 117.31),

    /** Fracción de la UMA diaria exenta para vales de despensa. */
    'food_vouchers_uma_share' => 0.40,

];
