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

    /*
    |--------------------------------------------------------------------------
    | Įkėlimas
    |--------------------------------------------------------------------------
    |
    | Naršyklė kelia failus tiesiai į originalų saugyklą pasirašytomis nuorodomis
    | (D-026), o serveris po kiekvieno failo patikrina objektą (D-027).
    |
    */

    'upload' => [
        'max_file_bytes' => 25 * 1024 * 1024,
        'extensions' => ['jpg', 'jpeg', 'heic', 'png', 'tif', 'tiff'],

        // Kiek pasirašytų nuorodų išduodama viena užklausa ir kiek minučių jos galioja.
        'batch_size' => 50,
        'url_ttl_minutes' => 60,

        // Kiek failų daugiausia gali būti viename nutemptame aplanke.
        'max_plan_files' => 20000,

        // Kaip dažnai šlavėjas tikrina nuotraukas, kurių nuoroda baigė galioti, o patvirtinimo nebuvo.
        'sweep_every_minutes' => 15,

        // Naršyklė: kiek failų keliama vienu metu ir po kiek sekundžių kartojama nepavykus.
        'parallel' => 5,
        'retry_delays_seconds' => [5, 15, 30, 60, 120],

        // Naršyklė: nuoroda, kuriai liko mažiau minučių, nebenaudojama – prašoma naujos.
        'url_reuse_margin_minutes' => 10,

        // Naršyklė: kiek baitų failų laikoma atsargoje, kad eilę būtų galima atkurti perkrovus skirtuką.
        'restore_max_total_bytes' => 4 * 1024 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Limitai
    |--------------------------------------------------------------------------
    |
    | Free: 15 GB originalų ir 1 GB paklaida (D-006, B-02 PR 2). ftdsk+ ribos neturi.
    |
    */

    'quota' => [
        'free_bytes' => 15 * 1024 * 1024 * 1024,
        'free_tolerance_bytes' => 1024 * 1024 * 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | Originalų saugykla
    |--------------------------------------------------------------------------
    |
    | S3 suderinama saugykla: OVH Object Storage (D-024), vietoje – RustFS konteineris.
    | public_endpoint – adresas, kuriuo saugyklą pasiekia naršyklė, jei jis kitoks nei programos.
    |
    */

    'originals' => [
        'endpoint' => env('ORIGINALS_ENDPOINT'),
        'public_endpoint' => env('ORIGINALS_PUBLIC_ENDPOINT'),
        'region' => env('ORIGINALS_REGION'),
        'bucket' => env('ORIGINALS_BUCKET'),
        'key' => env('ORIGINALS_KEY'),
        'secret' => env('ORIGINALS_SECRET'),
        'path_style' => (bool) env('ORIGINALS_PATH_STYLE', true),
    ],

];
