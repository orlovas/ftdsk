<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Įrenginio sesija
    |--------------------------------------------------------------------------
    |
    | Fotografas prisijungia be slaptažodžio: įrenginys gauna ilgalaikį slapuką,
    | kurio maiša saugoma lentelėje device_sessions (D-071, D-072).
    |
    */

    'device' => [
        'cookie' => 'ftdsk_device',
        'lifetime_minutes' => 60 * 24 * 365,
        'touch_after_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pakvietimai
    |--------------------------------------------------------------------------
    */

    'invite' => [
        'valid_days' => 7,
        'max_devices' => 3,
    ],

];
