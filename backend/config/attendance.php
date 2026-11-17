<?php

return [

    /*
    | Checadas que se registran al mismo tiempo. Si llegan más, se encolan en
    | Redis (cola deferred-punches) con su hora real y la app o el kiosko
    | reciben 202 "Tu registro está en proceso".
    */
    'max_concurrent_punches' => (int) env('PUNCH_MAX_CONCURRENT', 40),

];
