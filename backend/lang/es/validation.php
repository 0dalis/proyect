<?php

// Solo las claves que se usan sin mensaje propio; lo demás cae al inglés de Laravel.
return [
    'min' => ['string' => 'El campo :attribute debe tener al menos :min caracteres.'],
    'max' => ['string' => 'El campo :attribute no puede tener más de :max caracteres.'],
    'password' => [
        'letters' => 'La :attribute debe tener al menos una letra.',
        'mixed' => 'La :attribute debe combinar mayúsculas y minúsculas.',
        'numbers' => 'La :attribute debe tener al menos un número.',
        'symbols' => 'La :attribute debe tener al menos un símbolo (por ejemplo ! @ # $ % & * ?).',
        'uncompromised' => 'Esta :attribute apareció en una filtración de datos; elige otra.',
    ],
    'attributes' => ['password' => 'contraseña'],
];
