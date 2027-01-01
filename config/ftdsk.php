<?php

use App\Media\GifHandler;
use App\Media\ImageHandler;
use App\Services\Billing\CardUpdateHandler;
use App\Services\Billing\DisputeHandler;
use App\Services\Billing\InvoicePaidHandler;
use App\Services\Billing\InvoicePaymentFailedHandler;
use App\Services\Billing\RefundFailedHandler;
use App\Services\Billing\RefundHandler;
use App\Services\Billing\SubscriptionHandler;

// Kiek neatšauktų įrenginių gali būti vienoje paskyroje (D-071, D-072): ir per pakvietimą, ir per nuorodą iš laiško.
$maxDevices = 3;

// Iki kada galioja ftdsk+ pagal nutylėjimą (D-328): ir pakvietimo plan_until, ir tekstas lendinge.
$planUntil = '2028-03-31';

// Vienos nuotraukos kopijavimo riba (D-110, D-167): ją viršijus užduotis nutraukiama, o eilės retry_after (žemiau ir
// config/queue.php) turi būti didesnis, kitaip eilė tą pačią nuotrauką atiduotų antram darbuotojui.
$archiveCopyTimeout = 10 * 60;

// Slapukų vardų priešdėlis (S4): „__Host-“ – naršyklė priima slapuką tik su Secure, kelio „/“ ir be domain, todėl jis
// priklauso vienam serveriui (ftd.sk arba vienam fotografo subdomenui). Sesijos slapukas – config/session.php (ta pati
// FTDSK_COOKIE_PREFIX); tikrina tests/Feature/SubdomainRoutingTest.
$cookiePrefix = env('FTDSK_COOKIE_PREFIX', '__Host-');

// Lightroom įskiepio versija (L11): iš jos sudaromas ir ZIP vardas (D-501).
$pluginVersion = '0.1.3';

return [

    // Kokiu laiku fotografui rodomos datos (programa ir duomenų bazė dirba UTC).
    'display_timezone' => 'Europe/Vilnius',

    // Šiukšlinė (D-358): ištrinta nuotrauka ar galerija tiek dienų atkuriama.
    'trash' => [
        'days' => 14,
        // Fizinis ištrynimas negrįžtamas, todėl pagal nutylėjimą išjungtas; gamyboje įjungia Sergej (.env).
        'purge_enabled' => (bool) env('FTDSK_TRASH_PURGE', false),
        'purge_at' => '02:30',
        // Atsarga po termino: atkūrimas, prasidėjęs paskutinę akimirką, turi baigtis anksčiau už trynimą.
        'purge_grace_minutes' => 60,
        // Duomenų bazės iškrovos antroje saugykloje laikomos ne ilgiau (D-365). Naujausia netrinama niekada.
        // 45, ne 60: „iš visų kopijų per 60 dienų“ skaičiuojama nuo ištrynimo, o ištrinta nuotrauka dar days dienų guli šiukšlinėje.
        'dump_days' => 45,
    ],

    /*
    |--------------------------------------------------------------------------
    | Įrenginio sesija
    |--------------------------------------------------------------------------
    |
    | Fotografas prisijungia be slaptažodžio: įrenginys gauna ilgalaikį slapuką,
    | kurio maiša saugoma lentelėje device_sessions (D-071, D-072).
    |
    */

    // Pagalbos serveris (help.ftdsk.com). Tuščias serveris – nieko nekeičia; išjungus – visas serveris 404, išskyrus /up.
    'help' => [
        'host' => env('FTDSK_HELP_HOST'),
        'enabled' => (bool) env('FTDSK_HELP_ENABLED', false),
        // Kiek dienų laikomas straipsnio HTML talpykloje (raktas – tekstas, todėl pasenusio turinio nerodo).
        'cache_days' => 30,
    ],

    // Fotografų subdomenai (D-281, G4): šaknis – tuščia reiškia APP_URL serverį (vietoje ir CI – localhost, tad *.localhost).
    'subdomains' => [
        'root' => env('FTDSK_ROOT_DOMAIN'),
        // Ar „pasidalinti“ nuorodos ir laiškai veda į <vardas>.<šaknis> (D-318). Įjungti tik kai veikia wildcard TLS (G5).
        'links' => (bool) env('FTDSK_SUBDOMAIN_LINKS', false),
    ],

    'device' => [
        'cookie' => $cookiePrefix.'ftdsk_device',
        'lifetime_minutes' => 60 * 24 * 365,
        'touch_after_minutes' => 5,

        // Tiek dienų nenaudotas įrenginys ir Lightroom tokenas nebegalioja (ExpiresWhenIdle); absoliučios ribos nėra.
        'idle_days' => 180,
        // Kada kasnakt ištrinami atjungtų įrenginių naršyklės duomenys.
        'forget_at' => '03:25',

        'max_per_account' => $maxDevices,
        // ftdsk+: sąlygose „neribojamas“ (D-299, 24-LEGAL-PROD.md 3.2); techninė riba nuo klaidos ar nutekėjusios paskyros (Sergej, 2026-12-21).
        'max_per_account_plus' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pakvietimai
    |--------------------------------------------------------------------------
    */

    'invite' => [
        'valid_days' => 7,
        'max_devices' => $maxDevices,
    ],

    /*
    |--------------------------------------------------------------------------
    | Prisijungimas el. paštu
    |--------------------------------------------------------------------------
    |
    | Naujame įrenginyje fotografas įveda paskyros el. paštą ir gauna vienkartinę nuorodą (D-073). Forma visada tik
    | pastato užduotį su adresu į eilę „mail“, o paskyrą ieško ir laišką siunčia užduotis: atsakymas ir jo laikas
    | nepriklauso nuo to, ar adresas yra. Per „decay_minutes“: užklausų iš vieno IP (IPv6 – iš „ipv6_prefix“ tinklo) ir
    | laiškų adresui iš to paties tinklo; dar lubos laiškams adresui per parą. Pasiekus laiškų ribą laiškas tyliai
    | nesiunčiamas. Kaina: kas žino adresą ir turi ceil(20 / 3) = 7 skirtingus IPv4 adresus ar IPv6 /48 tinklus, gali
    | parai išnaudoti lubas, ir savininkas tą parą laiško negaus. Ribos teisingos tik su tikru kliento IP (už tarpinio
    | serverio – trusted proxies, PR 7).
    |
    */

    'login' => [
        'link_ttl_minutes' => 30,
        'decay_minutes' => 60,
        'max_requests_per_ip' => 10,
        'max_letters_per_email_and_network' => 3,
        'max_letters_per_email_per_day' => 20,
        'ipv6_prefix' => 48,
        'mail_queue' => 'mail',
    ],

    // Atvira registracija (D-316…D-318, D-415, G2). Tinklui – per_network_per_hour per valandą (IPv6 /48); laiškų riba –
    // `login`; šlamštą atsijoja paslėptas laukas (HumanCheck) ir mažiausias pildymo laikas.
    'register' => [
        'per_network_per_hour' => 20,
        'min_fill_seconds' => 3,
        // Nepatvirtinta registracija po tiek dienų ištrinama ir adresas (vardas) atsilaisvina (D-316, G3).
        // Dienos atsarga dėl neseniai prašytos nuorodos netaikoma registracijoms, senesnėms nei unverified_max_days (D-415).
        'unverified_days' => 7,
        'unverified_max_days' => 30,
        'prune_at' => '03:20',
        // Perspėjimas operatoriui, jei per paskutines 24 val. registracijų daugiau nei tiek (D-347); ne dažniau kaip kartą per parą.
        'alert_threshold' => (int) env('REGISTER_ALERT_THRESHOLD', 20),
    ],

    // Nepavykusios eilės užduotys (failed_jobs) saugomos tiek dienų: tiek laiko jas dar galima pakartoti (queue:retry).
    'failed_jobs' => [
        'keep_days' => 30,
        'prune_at' => '03:35',
    ],

    // Formų apsaugos nuo robotų (HumanCheck) pradžios žymės galiojimo laikas sekundėmis.
    'human_check' => [
        'max_age_seconds' => 2 * 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Adresai
    |--------------------------------------------------------------------------
    |
    | Fotografo adreso dalis ftd.sk/{fotografas}/… (B-02, 0.5): ilgis ir žodžiai, kurių negalima imti, nes jie
    | sutampa su kitais adresais (app, invite…) arba public/ aplankais. Po pirmos paskelbtos galerijos jos keisti
    | negalima. Albumo adreso dalis – pavadinimas ir atsitiktinė uodega, kad atviros galerijos nebūtų atspėjamos (D-138):
    | abėcėlėje nėra balsių, kad uodega neišeitų žodžiu.
    |
    */

    'account' => [
        'slug_min_length' => 3,
        'slug_max_length' => 63,
        // Fotografo duomenys galerijos pabaigoje; ne daugiau, nei telpa į stulpelius (migracija).
        'display_name_max_length' => 100,
        'link_max_length' => 255,
        'instagram_max_length' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rezervuoti vardai (D-324)
    |--------------------------------------------------------------------------
    |
    | Fotografo adreso dalis (ftd.sk/{vardas}/…) ir būsimi subdomenai negali būti šie žodžiai ar atitikti šiuos šablonus
    | (App\Support\SlugPolicy). Sąrašas bendras keliams ir subdomenams, todėl čia yra ir trumpesni nei account.slug_min_length
    | vardai. Jau esantys adresai nekeičiami ir nuo to nenutrūksta: tikrina tik naujo adreso skyrimas; kuriems esamiems adresams
    | tai dabar draudžiama, rodo `php artisan ftdsk:check-reserved`. Kiekvienas pirmas programos kelio segmentas (routes/web.php)
    | turi būti čia: tikrina ReservedNamesTest::test_every_first_path_segment_of_the_app_is_reserved. Tas pats su kiekvienu
    | public/ aplanku (js, fonts, img…, D-349): ReservedNamesTest::test_every_public_directory_is_reserved.
    |
    | Šablonuose „*“ – bet kokia ženklų eilutė (ir tuščia), „\d“ – vienas skaitmuo. Šablono „turi bank“ nėra (Sergej sprendimas):
    | panašius į banką vardus gaudo tik tikslūs vardai iš sąrašo.
    */

    'names' => [
        'reserved' => [
            // Techniniai.
            'www', 'mail', 'smtp', 'imap', 'pop', 'mx', 'ns', 'ns1', 'ns2', 'dns', 'cdn', 'static', 'assets', 'img', 'media',
            'files', 'api', 'app', 'admin', 'administrator', 'root', 'status', 'health', 'up', 'dev', 'test', 'staging', 'beta',
            'demo', 'localhost',
            // Programos keliai: dabartiniai (routes/web.php, public/) ir būsimi.
            // Kalbų kodai (pradinio puslapio adresai /en…): kiekviena ftdsk.locales kalba čia būtina (LocaleCoreTest).
            'en', 'lt',
            'invite', 'login', 'r', 'tv', 'css', 'js', 'fonts', 'downloads', 'vendor', 'storage', 'salygos', 'pranesti',
            'registracija', 'privatumas', 'subtvarkytojai', 'kainos', 'perkelti-galerijas', 'pagalba', 'help', 'support', 'kontaktai', 'blog',
            'ideas', 'bug-report',
            // Prekės ženklas ir pasitikėjimas.
            'ftdsk', 'ftd', 'jodian', 'jodians', 'smartakcija', 'hello', 'info', 'security', 'abuse', 'postmaster', 'billing',
            'saskaitos', 'mokejimai', 'paypal', 'bank',
            // Paskyra ir prisijungimas.
            'account', 'paskyra', 'prisijungti', 'password', 'slaptazodis', 'verify', 'patvirtinti', 'secure', 'update',
            // Konkurentai.
            'pixieset', 'pictime', 'pic-time', 'shootproof', 'smugmug', 'zenfolio', 'picflow',
            // Lietuvos bankai ir mokėjimai.
            'swedbank', 'seb', 'luminor', 'revolut', 'paysera', 'citadele', 'siauliubankas', 'urbo', 'montonio',
            // Lietuvos valstybės paslaugos ir pašto siuntos.
            'vmi', 'sodra', 'epaslaugos', 'registrucentras', 'gov', 'omniva', 'dpd', 'lpexpress', 'venipak', 'pastas',
            // Didelės platformos.
            'google', 'apple', 'facebook', 'instagram', 'microsoft', 'dropbox',
        ],

        'reserved_patterns' => ['login-*', 'ftdsk*', '*-ftdsk', 'admin*', '*-support', 'www\\d*'],
    ],

    // Kaip dažnai įkėlimo ekranas po įkėlimo klausia, ar galerija jau paskelbta.
    'share' => [
        'check_every_seconds' => 15,
    ],

    // Galerijos nuorodos paveikslas žinutėse (og:image, App\Services\ShareImages). Ne processing.variants: daromas
    // tik viršeliui. Ilgesnės nei max_bytes žinučių programėlės gali nerodyti, todėl kokybė mažinama žingsniais.
    'share_image' => [
        'width' => 1200,
        'height' => 630,
        'background' => [243, 243, 243],
        'quality' => 82,
        'quality_step' => 5,
        'max_bytes' => 300 * 1024,
        // Galerija su slaptažodžiu: sumažinama iki shrink_width taškų, ištempiama, suliejama (blur – Gauso sigma)
        // ir patamsinama (juodos dalis).
        'locked' => ['shrink_width' => 32, 'blur' => 12.0, 'darken' => 0.55],
        // Eilės jungtis (duomenų bazės), kaip dažnai tikrinama, ko trūksta, ir po kiek laiko bandoma iš naujo.
        'connection' => 'database',
        'check_every_minutes' => 5,
        'retry_after_seconds' => 6 * 3600,
    ],

    // Viršelio kadras (App\Support\CoverFrame): kiek daugiausia galima priartinti.
    'cover' => [
        'max_zoom' => 2,
        // Redaktorius (public/js/cover.js): kiek pikselių nuotrauką paslenka viena rodyklės klaviša.
        'key_step_pixels' => 12,
    ],

    'albums' => [
        'slug_base_length' => 80,
        'slug_suffix_length' => 6,
        'slug_suffix_alphabet' => 'bcdfghjkmnpqrstvwxz23456789',
    ],

    // Fotografo albumo ekranas: tinklelio eilės aukštis pikseliais prieš ištempiant – kompiuteryje ir telefone.
    'album_screen' => [
        'row' => 132,
        'row_phone' => 92,
        // „Dydis“ slankiklio ribos (kompiuteris).
        'row_min' => 84,
        'row_max' => 260,
        // Plytelės kairio viršutinio kampo kraštinė (px): paspaudimas jame prideda arba nuima, o ne žymi vieną.
        'corner' => 38,
        // Kiek sekundžių rodomas pranešimas apačioje („Nuoroda nukopijuota.“).
        'notice_seconds' => 4,
        // Kiek sekundžių po trynimo rodoma „Atkurti“.
        'undo_seconds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Skelbimas
    |--------------------------------------------------------------------------
    |
    | Albumas skelbiamas pats (D-074), kai nebėra keliamų ir apdorojamų nuotraukų ir tiek minučių niekas nesikeitė.
    | Pauzė reikalinga todėl, kad serveris nežino, kada naršyklė baigė siųsti: ji prašo parašų ir kuria eilutes
    | porcijomis (po 50), todėl tarp porcijų albumas gali atrodyti baigtas. Pauzė turi būti ilgesnė už šią spragą.
    |
    */

    'publication' => [
        'quiet_minutes' => 2,
        'check_every_minutes' => 1,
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

        // Kiek pasirašytų nuorodų išduodama viena užklausa ir kiek minučių jos galioja.
        'batch_size' => 50,
        'url_ttl_minutes' => 60,

        // Kiek failų daugiausia gali būti viename nutemptame aplanke.
        'max_plan_files' => 20000,

        // Kaip dažnai šlavėjas tikrina nuotraukas, kurių nuoroda baigė galioti, o patvirtinimo nebuvo.
        'sweep_every_minutes' => 15,
        // Saugyklai neatsakant, šlavėjas po tiek minučių baigia (likusieji – kitam kartui). Mažiau nei sweep_every_minutes.
        'sweep_gives_up_minutes' => 10,
        // Ne nuotrauka (rejected) tiek dienų matoma prie galerijos problemų, paskui šlavėjas ją perkelia į šiukšlinę, o iš
        // ten ji ištrinama kaip visi (D-358). Nepavykusių (failed) neliečia: tai gali būti gera nuotrauka.
        'rejected_days' => 30,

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
    | Apdorojimas
    |--------------------------------------------------------------------------
    |
    | Kiekvienai priimtai nuotraukai eilėje atsiranda užduotis (D-029): parašas, CRC32 ir SHA-256, variantai.
    | Nepavykus – tiek bandymų su pauze, paskui „failed“. Variantų sąrašas čia: trečias sluoksnis
    | (Q-051, Q-058) pridedamas viena eilute; „size“ – ilgesnė kraštinė, nedidinama.
    | Kokybės skaičiai – pradiniai, vizualiai juos turi patvirtinti Sergej.
    |
    */

    'processing' => [
        'queue' => 'previews',

        // Kiek kartų užduotis gali mesti klaidą (pvz., sugadintas failas), kol nuotrauka tampa „failed“ (D-029).
        'tries' => 3,
        'retry_after_seconds' => 60,

        // Visų bandymų riba, įskaitant atidėjimus, kai saugykla neprieinama: tai ne nuotraukos kaltė ir „tries“
        // neeikvoja. 60 × 120 s ≈ 2 val., paskui „failed“.
        'max_attempts' => 60,
        'unavailable_release_seconds' => 120,

        // Vienos užduoties riba. Ją viršijus nuotrauka tampa „failed“ iš karto: tas pats failas viršytų vėl.
        // DB_QUEUE_RETRY_AFTER (.env) turi būti didesnis, kitaip eilė užduotį atiduotų antram darbuotojui.
        'timeout_seconds' => 120,

        // Kol užduotis tai pačiai nuotraukai gyva, antra nestatoma (ShouldBeUnique), bet tik iki šio laiko: užraktas
        // baigiasi, nors atidėta užduotis gali gyventi iki ~2 val. Tada process-pending gali pastatyti dublį. Tai
        // nepavojinga (apdorojimas idempotentiškas), o ilgesnis užraktas atidėtų atkūrimą, jei užduotis dingtų.
        'unique_for_seconds' => 1800,

        // Kiek minučių nuotrauka turi išbūti „processing“, kad ftdsk:process-pending ją pastatytų iš naujo, ir
        // kaip dažnai tai tikrinama (tvarkaraštis, routes/console.php).
        'stuck_after_minutes' => 30,
        'pending_check_every_minutes' => 5,

        // „warning“: nukirstas ar sugadintas failas nepaverčiamas pusiau pilku vaizdu, o tampa nepavykusiu.
        // Jei tikri failai be reikalo tampa „failed“, nuleisk iki „truncated“ (PROCESSING_FAIL_ON) ir paleisk
        // ftdsk:process-pending --failed. Tikrų failų elgesys nepatikrintas.
        'fail_on' => env('PROCESSING_FAIL_ON', 'warning'),

        // Ant kokios spalvos paliekamas PNG permatomumas.
        'background' => [255, 255, 255],

        'variants' => [
            'thumb' => ['size' => 400, 'format' => 'webp', 'quality' => 80],
            'view' => ['size' => 1600, 'format' => 'jpg', 'quality' => 85],
            // Web size svečiui atsisiųsti (D-133, D-283): 2048 px, JPEG, be metaduomenų. Ne į fotografo limitą (Quota skaičiuoja
            // tik originalus). Senoms nuotraukoms – ftdsk:backfill-previews web (eilė backfill_queue).
            'web' => ['size' => 2048, 'format' => 'jpg', 'quality' => 85],
        ],

        // GIF ribos (darbuotojo atmintis 768 MB). Drobė (plotis × aukštis) didesnė – „failed“: ji dekoduojama visa.
        'max_gif_canvas_pixels' => 25_000_000,

        // Didžiausias originalo pikselių skaičius (plotis × aukštis), kurį bandoma apdoroti.
        'max_image_pixels' => 250_000_000,

        // Judanti peržiūra: plotis × aukštis × kadrai ir gauto WebP baitai. Viršijus bet kurį – peržiūra nejudanti.
        // Baitų riba – ir dėl svečio: peržiūra yra galerijos puslapyje, viršelyje ir įkeliama iš anksto.
        'max_animation_pixels' => 50_000_000,
        'max_animation_bytes' => 8_000_000,

        // Trūkstamų variantų (pvz., web prieš D-283 apdorotoms nuotraukoms) eilė. Darbuotojas ją ima paskutinę
        // (compose: --queue=mail,previews,backfill), todėl įkėlimų apdorojimo nestabdo.
        'backfill_queue' => 'backfill',
    ],

    /*
    |--------------------------------------------------------------------------
    | Medijos tipai
    |--------------------------------------------------------------------------
    |
    | Ką priimame (MED1). Raktas – photos.kind. `extensions`: plėtinys → Content-Type atiduodant originalą (jis ir
    | įkėlimo baltasis sąrašas); `handler`: App\Media\MediaHandler (parašas ir variantai); `max_bytes`: šio tipo failo
    | riba, null – paskyros riba. Naujas tipas – čia ir jo klasė; įkėlimo, ZIP ir saugyklos kodas nekeičiamas.
    | Į apimtį (quota) šiuo metu įskaičiuojami visų tipų originalai.
    |
    */

    'media' => [
        'types' => [
            'image' => [
                'extensions' => [
                    'jpg' => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'heic' => 'image/heic',
                    'png' => 'image/png',
                    'tif' => 'image/tiff',
                    'tiff' => 'image/tiff',
                ],
                'handler' => ImageHandler::class,
                'max_bytes' => null,
            ],
            'gif' => [
                'extensions' => ['gif' => 'image/gif'],
                'handler' => GifHandler::class,
                // Savos ribos nėra: ji pakeistų paskyros ribą (D-348).
                'max_bytes' => null,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Atsisiuntimas
    |--------------------------------------------------------------------------
    |
    | Originalą svečias atsisiunčia pasirašyta nuoroda tiesiai iš saugyklos (D-033). Nuoroda išduodama paspaudus
    | ir galioja tik tiek, kad atsisiuntimas prasidėtų.
    |
    | Content-Type nustatomas pagal originalo vardo plėtinį: telefonas pagal jį sprendžia, ar failą galima įrašyti
    | į „Nuotraukas“. Tipai – tie patys, kuriuos priima įkėlimas: abu ima juos iš media.types.
    |
    */

    'download' => [
        'url_ttl_minutes' => 15,
        'default_content_type' => 'application/octet-stream',

        // Telefono naršyklė meniu „Pasidalinti“ atidaro tik ~5 s po paspaudimo (Chrome, Safari). Jei failas
        // parsiųstas ilgiau nei tiek ir naršyklė atsisako, svečias prašomas bakstelėti dar kartą; jei greičiau –
        // atsisakymas tikras (pvz., Chrome Android nepriima HEIC), ir iškart pradedamas įprastas atsisiuntimas.
        'share_retry_after_ms' => 4000,

        // Kiek ilgiausiai mygtukas nereaguoja į antrą paspaudimą: kol meniu „Pasidalinti“ atsidaro (Chrome Android ne
        // visada praneša, kad jis užsidarė) ir ką tik pradėjus siųsti failą (atsitiktinis dvigubas bakstelėjimas).
        // Vėlesnis paspaudimas siuntimo metu jį nutraukia ir pradeda įprastą atsisiuntimą.
        'share_lock_ms' => 1500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Vienos nuotraukos peržiūros judesiai telefone
    |--------------------------------------------------------------------------
    |
    | Atiduodami naršyklei (#viewer-config).
    |
    */

    'viewer' => [
        // Kiek ms atsidaręs ar užsidaręs atsisiuntimų lapas nepriima bakstelėjimų: po pirštu atsiduria kita
        // nuoroda, ir dvigubo bakstelėjimo antras smūgis ją paspaustų.
        'sheet_quiet_ms' => 350,

        // Braukimas į šoną perverčia, kai kadras nutemptas toliau nei ši pločio dalis arba greičiau nei tiek px/ms.
        // Kraštinėje nuotraukoje kadras seka pirštą tik šia dalimi.
        'swipe_distance' => 0.22,
        'swipe_speed' => 0.45,
        'edge_resistance' => 0.25,

        // Juosta nuo kairio krašto paliekama iOS „atgal“; nuo kiek px aišku, į kurią pusę pirštas juda.
        'back_edge_px' => 24,
        'drag_slop_px' => 8,

        // Ilgiausias bakstelėjimas; per kiek ms ir px du bakstelėjimai yra vienas dvigubas; kiek ms po piršto matoma
        // širdelė. Kiek px nubraukus žemyn grįžtama į tinklelį; didžiausias priartinimas dviem pirštais.
        'tap_ms' => 500,
        'double_tap_ms' => 320,
        'double_tap_px' => 40,
        'burst_ms' => 420,
        'down_px' => 100,
        'max_zoom' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | ZIP dalys
    |--------------------------------------------------------------------------
    |
    | Visas albumas atsisiunčiamas paruoštomis dalimis iš saugyklos (D-039, D-041): be suspaudimo ir be ZIP64.
    | Dalis ne didesnė nei 3,5 GiB. Failų – ne daugiau 65 534: nuo 65 535 ZipStream jau reikalauja ZIP64.
    |
    */

    'zip' => [
        'max_part_bytes' => 7 * 512 * 1024 * 1024,
        'max_files' => 65534,
        // Multipart gabalas: tiek archyvo sukaupiama diske, prieš siunčiant. S3 reikalauja bent 5 MiB (išskyrus paskutinį).
        'upload_chunk_bytes' => 64 * 1024 * 1024,

        // Svečio ZIP dalies nuoroda tiesiai į saugyklą galioja tiek valandų (Q-060): per tiek turi pavykti ir pratęsti.
        'link_ttl_hours' => 6,
        // Kol kuri nors dalis neparuošta, svečio puslapis atsinaujina kas tiek sekundžių.
        'page_refresh_seconds' => 30,

        // Kaip dažnai ftdsk:reconcile-zips sulygina dalis su albumų sudėtimi (routes/console.php).
        'check_every_minutes' => 5,

        // Sudarymo užduotis. Jungtis „zip“ – config/queue.php: jos retry_after turi būti didesnis už timeout_seconds.
        // Pilna 3,5 GiB dalis vietoje sudaryta per ~5 min., OVH laikas nežinomas, todėl atsarga didelė.
        'build' => [
            'tries' => 3,
            'retry_pauses_seconds' => [60, 5 * 60],
            'timeout_seconds' => 2 * 60 * 60,
            // Po paskutinio nepavykusio bandymo tiek laiko dalis nestatoma.
            'pause_after_failure_seconds' => 6 * 60 * 60,
            // Kol užduotis gyva (laukia eilėje ar bandoma), antra tai pačiai daliai nestatoma, bet ne ilgiau nei tiek.
            'unique_for_seconds' => 24 * 60 * 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Visų albumų eksportas
    |--------------------------------------------------------------------------
    |
    | ToS 7.4, D-452: fotografas pats prašo ne dažniau kaip kartą per tiek dienų. Uždarymas ir nutraukimas – be ribos.
    | Paruošto eksporto nuorodos galioja link_days (D-450); daugiau nei 7 dienų S3 parašas neleidžia.
    | Joms pasibaigus, duomenų failą su svečių adresais ištrina ftdsk:purge-trash (D-502).
    |
    */

    'export' => [
        'regular_every_days' => 30,
        'link_days' => 7,
        // Po tiek valandų laukimo – perspėjimas operatoriui.
        'alert_after_hours' => 48,
        'check_every_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Prieiga prie galerijos
    |--------------------------------------------------------------------------
    |
    | Svečio slaptažodžio bandymai: tiek vienam albumui iš vieno IP (IPv6 – iš /64 tinklo), paskui iki tiek sekundžių
    | nepriimamas joks slaptažodis, net teisingas. Riba neskaičiuoja visų IP kartu, kad svetimas spėliotojas
    | neužrakintų galerijos tikriems svečiams.
    |
    | Slaptažodžio ilgis – ženklais (abiem slaptažodžiams; D-131, D-132). Ilgiausias dar ribojamas 72 baitais:
    | bcrypt likusius tyliai nukirstų. Laikino slaptažodžio galiojimas – dienomis nuo išsaugojimo (D-139).
    |
    */

    // Užklausų ribos adresams, kurie išduoda pasirašytas saugyklos nuorodas (PR 7), per minutę. Svečiai: originalo ir ZIP
    // dalies atsisiuntimas, skaičiuojama vienam IP (IPv6 – vienam /64: operatoriai įrenginiams duoda /64 iš bendro /48); riba
    // didelė, nes vestuvių svečiai gali sėdėti už vieno IP (vienas Wi-Fi). Fotografas: įkėlimo nuorodų porcijos (po 50,
    // D-026) – 453 failams reikia ~10 užklausų; skaičiuojama vienai paskyrai, nesvarbu, iš kurio tinklo.
    'rate_limits' => [
        'signed_links_per_minute' => 120,
        'guest_ipv6_prefix' => 64,
        'upload_links_per_minute' => 60,
        // Pirkimo formos pateikimai vienai paskyrai (ftdsk+, Checkout Session kūrimas).
        'billing_checkout_per_minute' => 10,
        // Stripe vebhukas: viena riba tinklui (Stripe siunčia iš nedaugelio adresų); virš ribos – 429 ir Stripe pakartoja.
        'stripe_webhook_per_minute' => 300,
        // Lightroom API: įkeliant nuotrauką – dvi užklausos. Tinklo riba didesnė: už vieno adreso gali būti keli fotografai.
        'api_per_token_per_minute' => 300,
        'api_per_network_per_minute' => 600,
        // RAW nuorodos svečiui – atskirai, kad visų RAW atsisiuntimas neužimtų originalų ir ZIP ribos tam pačiam tinklui.
        'raw_links_per_minute' => 300,
        // Svečio širdelės (rašymas be prisijungimo, D-282): visos užklausos ir, griežčiau, el. pašto įvedimas. Vienam
        // tinklui: per vestuves svečiai sėdi už vieno IP.
        'guest_favorites_per_minute' => 240,
        'guest_identify_per_minute' => 20,
        // Nauji adresai vienoje galerijoje iš vieno tinklo per valandą (vietoje, kur visi už vieno IP, – su atsarga).
        'new_guests_per_hour' => 60,
        // Objekto turinio patikros po 412 per minutę vienai paskyrai.
        'content_checks_per_minute' => 10,
    ],

    // Svečių atranka (docs/favorites.md). Riba saugo duomenų bazę nuo išgalvotų adresų.
    'favorites' => [
        'max_guests_per_album' => 500,
        // Didžiausias N, kurį fotografas gali nurodyti adresui (stulpelis – smallint).
        'max_pick_limit' => 5000,
        // Ar fotografui siūlomas režimas „el. paštas prieš atsisiuntimą“ (GuestEmailAsk::Download). Įjungti kartu su
        // adreso langu svečio galerijoje: be jo svečias neturi kur įrašyti adreso ir neatsisiųstų nieko.
        'download_ask_offered' => true,
    ],

    'gallery_access' => [
        'max_attempts' => 10,
        'decay_seconds' => 15 * 60,
        'password_min_length' => 6,
        'password_max_length' => 32,
        'temporary_default_days' => 7,
        'temporary_max_days' => 90,
    ],

    // PIN atsisiuntimui (P3). Bandymai – vienai galerijai iš vieno tinklo (kaip slaptažodžio): išvalius slapukus nauja sesija
    // naujų bandymų neduoda. 10 per 15 min. – iki 960 per parą iš 10 000 galimų; mažiau neduodame, nes per šventę svečiai
    // sėdi už vieno IP. IPv6 tinklas – /48, ne /64: vienas ryšys dažnai gauna /56 ar /48, o keturis skaitmenis iš
    // šimtų /64 tinklų atspėtų per kelias valandas.
    'download_pin' => [
        'digits' => 4,
        'max_attempts' => 10,
        'decay_seconds' => 15 * 60,
        'ipv6_prefix' => 48,
    ],

    /*
    |--------------------------------------------------------------------------
    | Peržiūrų saugykla
    |--------------------------------------------------------------------------
    |
    | Gamyboje Bunny Storage (D-028): zona ir raktas. Vietoje ir testuose – aplankas.
    |
    */

    'previews' => [
        'driver' => env('PREVIEWS_DRIVER', 'folder'),

        'folder' => [
            'path' => env('PREVIEWS_FOLDER', storage_path('app/previews')),
        ],

        'bunny' => [
            'storage_host' => env('BUNNY_STORAGE_HOST', 'storage.bunnycdn.com'),
            'zone' => env('BUNNY_STORAGE_ZONE'),
            'access_key' => env('BUNNY_STORAGE_KEY'),
            // Pull zonos adresas, per kurį svečiai atidaro peržiūras, pvz. https://ftdsk.b-cdn.net.
            'public_url' => env('BUNNY_PUBLIC_URL'),
            // Pull zonos „Token Authentication“ raktas (Q-067). Tuščias – adresai be termino. Tvarka: raktas čia, tada
            // jungiklis Bunny skydelyje (docs/manual-check.md).
            'token_key' => env('BUNNY_TOKEN_KEY'),
            // Paros riba (UTC), iki kurios adresas galioja, skaičiuojant nuo šios paros pradžios: su 2 – nuo 24 iki 48 valandų.
            'link_days' => 2,
            'timeout_seconds' => 30,
        ],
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
        // Kiek kartų daugiau už rodomą ribą gali užimti viskas, kas dar guli saugykloje: nuotraukos, šiukšlinė ir netinkami
        // failai (Sergej, 2027-01-01: Free – 30 GB).
        'stored_factor' => 2,
    ],

    // Lightroom įskiepio API (L6, L7). touch_after_minutes – kaip dažnai atnaujinamas tokeno „paskutinį kartą naudotas“.
    'api' => [
        'max_tokens' => 5,
        'touch_after_minutes' => 5,
    ],

    // Įskiepio versijos (L11): įskiepis paleidžiamas tikrina ir duoda nuorodą į naują. Ta pati versija – Info.lua ir FtdskTransport.lua.
    // Failas (D-501) sukuriamas `make plugin-zip` ir guli public/; versija varde, kad naršyklė neduotų seno iš podėlio.
    'plugin' => [
        'latest_version' => $pluginVersion,
        'minimum_version' => '0.1.0',
        'download_url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/downloads/ftdsk-lightroom-'.$pluginVersion.'.zip',
    ],

    /*
    |--------------------------------------------------------------------------
    | RAW (D-352…D-355)
    |--------------------------------------------------------------------------
    |
    | Tik ftdsk+: atskira nuo nuotraukų kvota paskyrai, viena kopija originalų saugykloje, įkėlimas tiesiai iš naršyklės.
    |
    */

    'raw' => [
        'quota_bytes' => 1024 ** 4,
        'file_bytes' => 200 * 1024 * 1024,
        'extensions' => ['cr2', 'cr3', 'nef', 'nrw', 'arw', 'raf', 'rw2', 'orf', 'dng', 'pef'],
        // Redagavimo programų šalutiniai failai (Q-105): be jų dingtų Lightroom pakeitimai.
        'sidecar_extensions' => ['xmp'],
        'sidecar_bytes' => 1024 * 1024,
        // Kiek nuorodų vienoje porcijoje ir kiek minučių jos galioja: lėtu ryšiu didelė porcija nespėtų.
        'batch_size' => 10,
        'url_ttl_minutes' => 60,
        // Naršyklė: ką tik gautą nuorodą tiek sekundžių naudoja netikrinusi termino (jos laikrodis gali skubėti).
        'url_trust_seconds' => 60,
        // Naršyklė: kiek failų keliama vienu metu. Mažiau nei nuotraukų – vienas RAW iki 200 MB.
        'parallel' => 3,
        // D-354, Q-103: po ftdsk+ pabaigos RAW saugomi tiek dienų; laiškai – likus tiek dienų.
        'erase_after_days' => 90,
        'erase_notice_days' => [30, 7],
        // Iš šiukšlinės RAW grąžinami tik jei iki ištrynimo pagal datą liko bent tiek valandų: tiek duodama atsisiųsti.
        'restore_min_hours' => 24,
        // Automatinis RAW trynimas po ftdsk+ (D-354) turi savo jungiklį: įjungiamas tik kai /salygos apie jį pasako (Q-122).
        // Reikia ir FTDSK_TRASH_PURGE=true.
        'expiry_purge_enabled' => (bool) env('FTDSK_RAW_EXPIRY_PURGE', false),
        // Atsisiunčiant: kiek sekundžių be nė vieno baito laikoma, kad ryšys „pakibo“, ir užklausa kartojama.
        'download_stall_seconds' => 60,
        // Po tiek valandų nuo nuorodos galiojimo pabaigos neatsiradęs failas laikomas neįkeltu.
        'abandon_after_hours' => 6,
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
        // Įkėlimo nuorodos su „If-None-Match: *“. Įjungti tik kai kibiro CORS leidžia šią antraštę, kitaip
        // naršyklė neįkels nė vieno failo.
        'conditional_put' => (bool) env('ORIGINALS_CONDITIONAL_PUT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Antroji originalų kopija
    |--------------------------------------------------------------------------
    |
    | SFTP serveris kitame tiekėjui (D-110, D-167): gamyboje Hetzner Storage Box, vietoje – konteineris „sftp“.
    | Prisijungti galima slaptažodžiu arba privačiu raktu (failo keliu). host_fingerprint – serverio rakto
    | atspaudas: gamyboje jis privalomas, kitaip prisijungimą galima pasiklausyti (žr. AppServiceProvider).
    | root – katalogas serveryje, kuriame guli kopijos; raktai ten tokie patys kaip OVH (o/{paskyra}/{albumas}/{nuotrauka}).
    |
    */

    'archive' => [
        'host' => env('ARCHIVE_HOST'),
        'port' => (int) env('ARCHIVE_PORT', 22),
        'username' => env('ARCHIVE_USERNAME'),
        'password' => env('ARCHIVE_PASSWORD'),
        // Tuščias env (ARCHIVE_PRIVATE_KEY=) turi būti null: kitaip biblioteka bandytų įkelti tuščią raktą vietoj slaptažodžio.
        'private_key' => env('ARCHIVE_PRIVATE_KEY') ?: null,
        'passphrase' => env('ARCHIVE_PASSPHRASE') ?: null,
        'host_fingerprint' => env('ARCHIVE_HOST_FINGERPRINT') ?: null,
        'root' => env('ARCHIVE_ROOT', '/archive'),
        'timeout_seconds' => 30,
        // Kiek KARTŲ PAPILDOMAI bandoma prisijungti po nesėkmės, be pauzės (biblioteka daro 1 + max_tries bandymų, kiekvienas iki
        // timeout_seconds). Mažas skaičius: kitaip nepasiekiama saugykla užblokuoja darbininką minutėms; kartoja pati užduotis.
        // Storage Box leidžia ne daugiau 10 ryšių (D-153).
        'max_tries' => 1,

        // Ryšių biudžetas (D-153): kiekvienas kopijavimo darbuotojas laiko vieną SFTP ryšį. Likusieji skirti kitam
        // darbui toje pačioje dėžėje: duomenų bazės iškrovoms (D-147), atkūrimo komandai (PR 6d) ir žmogui per SSH.
        'connections' => [
            'limit' => 10,
            'copy_workers_max' => 4,
            'reserved_for_other' => 3,
        ],

        // Kopijavimo užduotis (D-110, D-167): OVH → Storage Box. Eilės jungtis „archive“ – config/queue.php.
        'copy' => [
            'connection' => 'archive',
            'timeout_seconds' => $archiveCopyTimeout,
            'queue_retry_after_seconds' => $archiveCopyTimeout + 5 * 60,
            // Visi bandymai, įskaitant atidėjimus dėl neprieinamos saugyklos (kaip processing.max_attempts). Tikra klaida
            // (kitoks turinys, nėra originalo) užduoties nekartoja: ji iškart tampa problema (žr. problem_pause_seconds).
            'tries' => 6,
            'unavailable_release_seconds' => 10 * 60,
            // Kiek laiko vienai nuotraukai negalima statyti antros užduoties. Ilgesnis už visus bandymus kartu, bet ne
            // per ilgas: jei darbuotojas žūtų, užraktas pats pasibaigtų.
            'unique_for_seconds' => 60 * 60,
            // Po tikros klaidos nuotrauka tiek laiko nestatoma iš naujo, kad nesikauptų nebaigti *.part failai dėžėje
            // (6a): kas 15 min. kartojama klaida per parą jų paliktų ~100. Problema matoma žurnale ir komandos išvestyje.
            'problem_pause_seconds' => 6 * 60 * 60,
            // Pirmas ArchiveStoreUnavailable atidaro „jungiklį“: tiek laiko nauji kopijavimai net nebandomi. Lygus
            // komandos periodui (15 min.): per parą ne daugiau ~100 bandymų, o kiekvienas nepavykęs gali palikti *.part.
            // Nuolatinė ne „Mismatch“ SFTP klaida (pilna dėžė, leidimai) irgi atrodo kaip neprieinama saugykla: ji kartojasi
            // tokiu tempu, kol ją pamatys 6c perspėjimas (nuotrauka per ilgai be kopijos, D-036).
            'breaker_seconds' => 15 * 60,
            // Kiek nuotraukų komanda pastato per vieną paleidimą (nuo seniausių): kad pirmas paleidimas su tūkstančiais
            // senų nuotraukų neužpildytų eilės; likusios pastatomos kitais paleidimais.
            'dispatch_batch' => 200,
            // Kas kiek minučių komanda ftdsk:archive-originals ieško nuotraukų be kopijos (D-110: kas 15 min.).
            'check_every_minutes' => 15,
            // Tvarkaraštis kopijuoja tik su ARCHIVE_COPY_ENABLED=true. Pagal nutylėjimą išjungta: vietinis .env gali
            // rodyti į tikrą OVH, o tada kas 15 min. būtų kopijuojami tikri originalai. Rankinis paleidimas nuo to nepriklauso.
            'enabled' => (bool) env('ARCHIVE_COPY_ENABLED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Programos rolė duomenų bazėje
    |--------------------------------------------------------------------------
    |
    | Serveryje programa jungiasi role be schemos teisių; ją sutvarko ftdsk:database-role, paleidžiama savininko
    | prisijungimu (compose.prod.yaml paslauga „migrate“). Kitur šių kintamųjų nėra.
    |
    */

    'database_role' => [
        'username' => env('DB_APP_USERNAME'),
        'password' => env('DB_APP_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Duomenų bazės iškrova
    |--------------------------------------------------------------------------
    |
    | Kartą per parą pg_dump, užšifruotas age, į tą pačią antrą saugyklą (D-147, B-02 PR 6). Serveris žino tik viešąjį
    | raktą (recipient): privataus rakto jame nėra, todėl pats iškrovos perskaityti negali. Senos iškrovos netrinamos
    | (2 invariantas).
    |
    */

    'database_dump' => [
        // Tvarkaraštis ir perspėjimas apie nesėkmę veikia tik su true. Rankinis paleidimas nuo to nepriklauso.
        'enabled' => (bool) env('DATABASE_DUMP_ENABLED', false),
        // age viešasis raktas „age1…“.
        'recipient' => env('DATABASE_DUMP_RECIPIENT') ?: null,
        // Kurios jungties (config/database.php) bazė iškraunama.
        'connection' => 'pgsql',
        // Katalogas antroje saugykloje (originalai guli po „o/“).
        'directory' => 'db',
        // Serverio .env kopijos (D-051): ftdsk:backup-env, paleidžia išleidimas su ENV_BACKUP_ENABLED=true.
        'env_directory' => 'env',
        // Kada kasdien (UTC).
        'daily_at' => '01:30',
        // pg_dump ir šifravimo riba (ir atkūrimo patikros).
        'timeout_seconds' => 10 * 60,
        // Kurių lentelių eilutes suskaičiuoja ftdsk:check-database-dump.
        'check_tables' => ['accounts', 'albums', 'photos'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Perspėjimai operatoriui (D-051, D-036)
    |--------------------------------------------------------------------------
    |
    | Kur siunčiami perspėjimai. „log“ (numatyta) – tik žurnalas, niekur nesiunčiama; „telegram“ – tikras čatas
    | „ftdsk“. Žetonas ir čato id tik iš env, repozitorijoje ir testuose tikrų reikšmių nėra. Vietoje (local, testing)
    | Telegram atsisakoma kurti, nebent aiškiai leista allow_in_local: .env gali rodyti į tikrus tiekėjus, o tikras
    | čatas neturi skambėti dėl vietinės duomenų bazės.
    |
    */

    'alerts' => [
        'driver' => env('ALERTS_DRIVER', 'log'),

        'telegram' => [
            // Tuščias env turi būti null, kaip archive.private_key.
            'token' => env('TELEGRAM_BOT_TOKEN') ?: null,
            'chat_id' => env('TELEGRAM_CHAT_ID') ?: null,
            'timeout_seconds' => 10,
            'allow_in_local' => (bool) env('ALERTS_TELEGRAM_ALLOW_LOCAL', false),
        ],

        // Antra kopija (D-036, D-172). Perspėjimai ir jų tikrinimas veikia tik su archive.copy.enabled: be kopijavimo
        // „nėra kopijos“ būtų amžina tiesa, o ne sutrikimas.
        'second_copy' => [
            // „Paruošta“ nuotrauka be archived_at tiek minučių jau yra problema (D-036: 2 val.).
            'stale_after_minutes' => 120,
            // Vienas epizodas – vienas perspėjimas. Kol sąlyga laikosi, primenama ne dažniau kaip kas tiek minučių
            // (12 val.); kai sąlyga išnyksta, siunčiama viena žinutė apie atsistatymą.
            'reminder_every_minutes' => 12 * 60,
            // Kas kiek minučių tikrinama (kaip archive.copy.check_every_minutes: kopijavimo komandos tempas).
            'check_every_minutes' => 15,
            // Kiek nuotraukų id išvardijama žinutėje; likusios – skaičiumi.
            'list_limit' => 10,
            // Užraktai (talpykloje): tikrinimo (nuo gyvos komandos užrakto iki jo pasibaigimo, jei komandą nutrauktų SIGKILL) ir
            // neatitikimų sąrašo (įrašo trukmė, kiek laukiama užrakto). Sąrašo įrašas trunka milisekundes.
            'check_lock_seconds' => 120,
            'mismatch_lock_seconds' => 10,
            'mismatch_lock_wait_seconds' => 3,
        ],

        // Serverio paleidimas (PR 7): žinutė, kai sistema veikia trumpiau nei tiek minučių ir apie šį paleidimą dar nepranešta.
        // Tikrinama kas check_every_minutes; laukiama, kol pakils tvarkaraštis, todėl žinutė reiškia „vėl veikia“.
        'server_started' => [
            'within_minutes' => 30,
            'check_every_minutes' => 5,
            // Paleidimo laikas, skaičiuojamas iš uptime, kas kartą kiek kitoks: tiek sekundžių skirtumo – tas pats paleidimas.
            'same_boot_seconds' => 120,
        ],

        // Nepavykę administratoriaus prisijungimai (D-206): perspėjama ne apie kiekvieną, o apie seriją. Serija baigiasi,
        // kai tiek minučių nebuvo nė vienos nesėkmės; kol ji tęsiasi, primenama ne dažniau kaip kas reminder_every_minutes.
        'admin_login' => [
            'quiet_minutes' => 30,
            'reminder_every_minutes' => 60,
            // Neišsiųstą žinutę bandoma siųsti ne dažniau kaip kas tiek sekundžių (Telegram laukiama iki 10 s).
            'retry_after_seconds' => 60,
        ],
    ],

    // Išorinis heartbeat (Q-076): healthchecks.io adresai, kuriuos tvarkaraštis „pingina“ po sėkmingos komandos. Jei pingų
    // neateina, healthchecks.io rašo į Telegram: taip pastebima, kad sustojo pats tvarkaraštis ar visas serveris. Tuščia – nepinginama.
    'heartbeat' => [
        // Kas every_minutes, kol veikia tvarkaraštis (healthchecks.io: periodas 5 min., grace 10 min.).
        'scheduler_url' => env('HEARTBEAT_SCHEDULER_URL') ?: null,
        'every_minutes' => 5,
        // Po sėkmingos ftdsk:dump-database (kartą per parą; periodas 1 d., grace 2 val.).
        'database_dump_url' => env('HEARTBEAT_DATABASE_DUMP_URL') ?: null,
        // Po sėkmingos ftdsk:check-second-copy (kas 15 min., tik su ARCHIVE_COPY_ENABLED; periodas 15 min., grace 30 min.).
        'second_copy_url' => env('HEARTBEAT_SECOND_COPY_URL') ?: null,
        'timeout_seconds' => 10,
    ],

    // Dūmų patikra po išleidimo (ftdsk:smoke, PR 7).
    'smoke' => [
        'timeout_seconds' => 60,
        // Apdorojimas ir paskelbimas (tvarkaraštis kas minutę) – keli darbuotojų ciklai.
        'wait_seconds' => 600,
        // Antra kopija statoma kas 15 min. (archive.copy.check_every_minutes), todėl laukiama ilgiau.
        'archive_wait_seconds' => 1500,
        'poll_seconds' => 5,
    ],

    // Paslaugos savininko administravimas (ADR-B17).
    'admin' => [
        // Be ADMIN_ENABLED=true maršrutai /admin neregistruojami (D-200). Produkcijoje įjungti tik po W1 (D-206).
        'enabled' => (bool) env('ADMIN_ENABLED', false),
        // Prisijungimo bandymai iš vieno IP per minutę (D-202).
        'login_attempts_per_minute' => 5,
        // Tiek nesėkmių vienam el. paštui iš vieno tinklo (IPv4 adresas, IPv6 /64) per lockout_minutes – ir iš to
        // tinklo juo prisijungti negalima lockout_minutes nuo paskutinės nesėkmės. Užraktą nuima tik laikas. D-202
        // užraktą taikė iš bet kurio adreso; pora „tinklas + el. paštas“ – vėlesnis Sergej sprendimas (2026-12-22).
        'lockout_after_failures' => 10,
        'lockout_minutes' => 15,
        // Didžiausias įrenginių skaičius, kurį administratorius gali sutarti paskyrai (LIM3): apsauga nuo rašybos klaidos.
        'terms_max_devices' => 100,
        // Priimamas ir tiek ankstesnių 30 s žingsnių kodas, jei telefono laikrodis vėluoja (D-202).
        'totp_drift_steps' => 1,
        // Sesija: baigiasi po tiek minučių be veiksmų ir bet kuriuo atveju po tiek valandų nuo prisijungimo (D-202).
        'idle_minutes' => 30,
        'absolute_hours' => 8,
        // Rašymo veiksmo patvirtinimas šviežiu TOTP kodu (D-203): po tiek neteisingų kodų vienam administratoriui
        // patvirtinimai nepriimami, kol nuo pirmos nesėkmės praeis step_up_lockout_minutes. Sėkmė skaitiklį nuvalo.
        'step_up_failures' => 5,
        'step_up_lockout_minutes' => 15,
        // Trumpiausias administratoriaus slaptažodis. Antras veiksnys (TOTP) privalomas, bet slaptažodis vis tiek
        // turi atlaikyti perrinkimą, jei nutekėtų duomenų bazė su maiša.
        'min_password_length' => 12,
        // Peržiūra view_* rašoma į action_log ne dažniau kaip kartą per tiek minučių tam pačiam administratoriui,
        // veiksmui ir taikiniui (D-205).
        'view_log_every_minutes' => 60,
        // Ilgiausias kvietimo galiojimas dienomis, kurį leidžia administravimo forma (W3). Komanda ftdsk:invite jo
        // netikrina; riba tik saugo nuo atsitiktinio „7000“ vietoj „7“.
        'invite_max_days' => 365,
        // Prisijungimo nuorodos iš administravimo (W4, D-204): savo riba vienai paskyrai, atskira nuo viešos formos ribų
        // (login.*), kad nei administratorius, nei pavogta jo sesija neužverstų fotografo pašto. Skaičiuojama nuo pirmo
        // laiško per login_links_decay_minutes.
        'login_links_per_account' => 3,
        'login_links_decay_minutes' => 60,
    ],

    // Vienintelis kalbų sąrašas (LOC1); pirma – numatytoji. App\Support\Locales – vienintelė vieta, kuri jį skaito: kitur
    // kalbos kodų palyginimų ir sąrašų nėra (tests/Architecture/LocalesTest). `og` – Open Graph, `date` – Carbon isoFormat.
    'locales' => [
        'lt' => ['og' => 'lt_LT', 'date' => 'YYYY [m.] MMMM D [d.]'],
        'en' => ['og' => 'en_US', 'date' => 'D MMMM YYYY'],
    ],

    // Naršyklės saugos antraštės (app/Http/Middleware/SecurityHeaders.php). Content-Security-Policy įjungta tikrai (S2b);
    // CSP_ENFORCE=false grąžina pranešamąjį režimą (Content-Security-Policy-Report-Only), jei politika ką nors
    // užblokuotų serveryje. Politikos adresai imami iš previews.bunny.public_url ir originals.public_endpoint
    // (jei jo nėra – originals.endpoint).
    'security' => [
        'csp_enforce' => (bool) env('CSP_ENFORCE', true),
    ],

    // Svečio kalba viešosiose galerijose (D-062, D-096): pirmą kartą – pagal Accept-Language, vėliau – slapuke.
    'guest_locale' => [
        'cookie' => $cookiePrefix.'ftdsk_guest_locale',
        'lifetime_minutes' => 60 * 24 * 365,
    ],

    // Pranešimai apie neteisėtą turinį /pranesti (DSA 16 str., D-273, D-304). Šlamštas – be išorinių paslaugų: tiek pateikimų
    // vienam tinklui (IPv6 – rate_limits.guest_ipv6_prefix) per valandą, ir ne greičiau nei per tiek sekundžių nuo formos
    // atidarymo (robotai pildo iš karto). Eilutė ištrinama po keep_years nuo sprendimo (be sprendimo – nuo gavimo, D-304);
    // ftdsk:prune-reports kasdien prune_at (UTC).
    'reports' => [
        'per_network_per_hour' => 5,
        'min_fill_seconds' => 3,
        'explanation_max_length' => 5000,
        'keep_years' => 3,
        'prune_at' => '02:30',
    ],

    // Paskyros el. pašto keitimas iš administravimo (D-208, D-306): nuoroda naujam adresui galioja link_ttl_hours, prašymai
    // senesni nei keep_days ištrinami kasdien prune_at (UTC).
    'email_change' => [
        'link_ttl_hours' => 24,
        'keep_days' => 30,
        'prune_at' => '02:45',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tarifo galiojimas (D-327, D-328)
    |--------------------------------------------------------------------------
    |
    | default_until – ftdsk+ pakvietimo galiojimo pabaiga, jei išduodant nenurodyta kita (įrašoma į invites.plan_until ir
    | aktyvavus pereina į paskyrą). Pasibaigus: ftdsk:expire-plans perkelia paskyrą į Free, nauji failai keliami pagal Free ribas,
    | įkelta lieka matoma. notice_days – už kiek dienų siunčiamas laiškas; expire_at – kada kasdien paleidžiama komanda (UTC).
    |
    */

    'plan' => [
        'default_until' => $planUntil,
        // D-456: likus 30 ir 7 dienoms – iš ftdsk:expire-plans pagal datą; pabaigos dieną – kai komanda perkelia paskyrą į Free.
        'notice_days' => [30, 7],
        'notice_on_end' => true,
        'expire_at' => '03:40',
    ],

    // ftdsk+ mokėjimas per Stripe (D-458, B10). docs/billing.md.
    'billing' => [
        // Pirkimas atidarytas žmonėms (D-492): išjungta, kol Sergej neįjungia FTDSK_BILLING_ENABLED, t. y. kol neįdėtas
        // billing-cabinet su veikiančiu atšaukimo mygtuku. /app/billing* tada atsako 404; vebhukas nuo vėliavos nepriklauso.
        'enabled' => (bool) env('FTDSK_BILLING_ENABLED', false),
        // Stripe Checkout adresas vienoje vietoje: iš čia skaito CSP form-action (D-484) ir šliuzo grąžinto adreso patikra.
        'checkout_host' => 'https://checkout.stripe.com',
        // „Rinktis ftdsk+“ atsiranda tiek dienų prieš plan_until (B10); anksčiau mygtuko nėra.
        'window_days' => 30,
        // Stripe Checkout: subscription_data.trial_end turi būti bent tiek valandų į priekį (Stripe API, 2026-12-18).
        'trial_end_min_hours' => 48,
        // Checkout sesijos expires_at (Stripe leidžia 30 min.–24 val.); tiek pridedama prie trial_end minimumo atsargai.
        'checkout_session_minutes' => 60,
        // Atsarga virš checkout_session_minutes billing_cycle_anchor pabaigai, kad pirkimo metu inkaras netaptų praeitimi.
        'anchor_buffer_minutes' => 5,
        // Stripe-Signature laiko riba abiem kryptimis (Stripe bibliotekų numatytoji – 5 min.).
        'webhook_tolerance_seconds' => 300,
        // Stripe vebhuko paslaptis (whsec_…, test režimas). Tik iš aplinkos; skaito tik StripeWebhookController.
        'stripe_webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // Didžiausias vebhuko kūnas baitais: Stripe įvykiai ~ keli KB, didesnis – ne Stripe (413 prieš bet kokį darbą).
        'webhook_max_bytes' => 262144,
        // Gyvo režimo (livemode=true) įvykiai nevykdomi, kol Sergej sąmoningai neįjungs (kol kas tik test režimas).
        'allow_live_events' => (bool) env('STRIPE_ALLOW_LIVE_EVENTS', false),
        // Stripe įvykio tipas => apdorotojo klasė (WebhookHandler). Nežinomi tipai tik užrašomi.
        'webhook_handlers' => [
            'invoice.paid' => InvoicePaidHandler::class,
            'invoice.payment_failed' => InvoicePaymentFailedHandler::class,
            'customer.subscription.created' => SubscriptionHandler::class,
            'customer.subscription.updated' => SubscriptionHandler::class,
            'customer.subscription.deleted' => SubscriptionHandler::class,
            'charge.dispute.created' => DisputeHandler::class,
            'charge.dispute.closed' => DisputeHandler::class,
            'charge.refunded' => RefundHandler::class,
            'refund.failed' => RefundFailedHandler::class,
            'checkout.session.completed' => CardUpdateHandler::class,
        ],
        // Pirmas nesėkmingas pratęsimo bandymas pratęsia plan_until tiek dienų, kartą už sąskaitą (D-485).
        'grace_days' => 15,
        // Tiek valandų po apmokėto laikotarpio pabaigos pratęsiama prenumerata dar lieka ftdsk+ (Account::awaitsRenewal): Stripe
        // sąskaitą nuskaičiuoja maždaug po valandos, likusios valandos – vėluojančiam vebhukui.
        'renewal_grace_hours' => 6,
        // Vartotojas gali atsisakyti per tiek dienų nuo pirmo mokėjimo (D-463, ToS 12.1): įstatymo terminas, netrumpinti.
        'withdrawal_days' => 14,
        // Metiniam prenumeratoriui priminimas apie pratęsimą išeina likus tiek dienų iki plan_until (D-292); turi būti iš plan.notice_days.
        'renewal_reminder_days' => 30,
        // Kainos garantija pakviestiems (D-269, D-481): nustatoma migracija esamiems ir aktyvuojant naują pakvietimą su ftdsk+.
        'price_locked_until' => '2030-03-31',
        // Dvi numeracijos (D-276). Serija ir numerio ilgis – juodraštis, galutinis formatas laukia VMI (Q-087).
        // draft: PDF pažymimas „JUODRAŠTIS“, kol VMI neatsakė; su gyvais mokėjimais juodraščio PDF nekuriamas (InvoicePdf).
        // Juodraštį nuima tik aiškus „false“: tuščias kintamasis – ne sprendimas. locale – abiejų dokumentų kalba.
        'invoice' => ['series' => 'FTD', 'draft' => env('BILLING_INVOICE_DRAFT', true) !== false, 'locale' => 'lt'],
        'credit_note' => ['series' => 'FTDK'],
        // Pirmasis mėnuo buhalterijos CSV (D-490): anksčiau mokėjimų nebuvo.
        'first_month' => '2026-12',
        'number_digits' => 6,
        // Kas tiek minučių sukuriami išduotų dokumentų PDF (ftdsk:invoice-pdfs).
        'pdf_every_minutes' => 5,
        // Po tiek minučių be PDF – perspėjimas operatoriui: trumpas saugyklos sutrikimas susitvarko pats.
        'pdf_alert_after_minutes' => 60,
        // Stripe slaptas raktas (test režimas: sk_test_…). Tik iš aplinkos; skaito tik AppServiceProvider (StripeSdkTest).
        'stripe_secret' => env('STRIPE_SECRET'),
        // Kurią /salygos redakciją pirkėjas priėmė (billing_profiles.terms_version): keisti kartu su sąlygų tekstu. Juodraštis.
        'terms_version' => env('BILLING_TERMS_VERSION', 'draft-2026-12'),
        // Pirkėjo formos laukų ilgiai: tokie pat kaip billing_profiles stulpeliai (D-478); formos tikrinimas ir maxlength.
        'field_max' => ['name' => 200, 'company_code' => 20, 'vat_code' => 20, 'address' => 300],
        // Šalys, kurių pirkėjams parduodame (B11, D-460): ES pridedama čia po Q-086.
        'countries' => ['LT'],
        // Stripe Price id iš aplinkos (test režimas – test id; raktų čia nėra). „invited“ – D-269 kaina pakviestiems.
        'prices' => [
            'month' => ['normal' => env('STRIPE_PRICE_MONTH'), 'invited' => env('STRIPE_PRICE_MONTH_INVITED')],
            'year' => ['normal' => env('STRIPE_PRICE_YEAR'), 'invited' => env('STRIPE_PRICE_YEAR_INVITED')],
        ],
    ],

    'robots' => [
        // DI robotai: fotografų subdomenuose (galerijose) jiems „Disallow: /“ (Sergej, 2026-12-30); pagrindiniame domene leidžiama
        // visiems. Nuorodų peržiūrų robotų (facebookexternalhit, WhatsApp, TelegramBot, Twitterbot) čia būti negali – dingtų
        // galerijų kortelės. Vardai sutikrinti 2026-12-30 su savininkų dokumentais: developers.openai.com/api/docs/bots,
        // support.claude.com/en/articles/8896518, docs.perplexity.ai, developers.google.com (common crawlers),
        // support.apple.com/119829, commoncrawl.org/ccbot, developers.facebook.com (web crawlers). Išimtis – Bytespider:
        // ByteDance dokumento rasti nepavyko, vardas iš antrinių šaltinių.
        'ai_user_agents' => [
            'GPTBot', 'OAI-SearchBot', 'ChatGPT-User',
            'ClaudeBot', 'Claude-SearchBot', 'Claude-User',
            'PerplexityBot', 'Perplexity-User',
            'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider',
            'meta-externalagent', 'meta-externalfetcher', 'meta-webindexer',
        ],
    ],
    // Pradinis puslapis ftd.sk (D-247, D-249, D-251): kol neįjungta atvira registracija, paslėptas už vėliavos.
    'landing' => [
        'enabled' => (bool) env('LANDING_ENABLED', false),
        'price_monthly_cents' => 1990,
        'price_yearly_cents' => 19900,
        'free_until' => $planUntil,
        'credit_months' => 12,
        'shutdown_notice_days' => 90,
        // Nuo kurio mėnesio bus galima pirkti ftdsk+: rodoma, kol pirkimas išjungtas (Sergej, 2026-12-30).
        'plus_from' => '2027-03',
        // Po ftdsk+ pabaigos po tiek dienų nuotraukos virš nemokamo plano gali būti ištrintos (sąlygų 7.2 d).
        'plus_end_keep_days' => 90,
        // Senų galerijų perkėlimas: kiek galima įkelti ir per kiek dienų nuo ftdsk+ įjungimo (sąlygų 4.6).
        'import_days' => 90,
        'import_bytes' => 1024 * 1024 * 1024 * 1024,
        // Kada funkcijų palyginimas „/perkelti-galerijas“ tikrintas pačių paslaugų svetainėse ir kur. Keičiant eilutę
        // (lang/*/landing.php, move.compare) tikrinti iš naujo ir atnaujinti datą.
        'compare_checked_on' => '2027-01-02',
        'compare_sources' => [
            'Pixieset' => [
                'https://pixieset.com/pricing/',
                'https://help.pixieset.com/hc/en-us/articles/9731769811469-Controlling-Slideshows-in-Client-Gallery',
                'https://help.pixieset.com/hc/en-us/articles/115002962291-Adding-a-collection-password',
                'https://help.pixieset.com/hc/en-us/articles/34126787845133-Uploading-RAW-files-to-Client-Gallery',
                'https://help.pixieset.com/hc/en-us/articles/115003009832-How-do-I-install-the-Lightroom-Plugin',
                'https://help.pixieset.com/hc/en-us/articles/115003506032-Adding-and-applying-watermarks',
            ],
            'Pic-Time' => [
                'https://www.pic-time.com/pricing',
                'https://www.pic-time.com/features/client-galleries',
                'https://help.pic-time.com/en/articles/7915295-how-do-i-create-a-slideshow',
                'https://help.pic-time.com/en/articles/7905048-what-is-the-difference-between-public-and-private-galleries',
                'https://help.pic-time.com/en/articles/7915442-how-do-i-prepare-files-for-upload',
            ],
        ],
        'signup_url' => env('LANDING_SIGNUP_URL') ?: null,
        'demo_url' => env('LANDING_DEMO_URL') ?: null,
        // Kiti pavyzdžiai bloke „Pavyzdinės galerijos“; tuščias adresas – to pavyzdžio nėra. Vestuvės – demo_url.
        'demo_urls' => [
            'family' => env('LANDING_DEMO_FAMILY_URL') ?: null,
            'event' => env('LANDING_DEMO_EVENT_URL') ?: null,
            'product' => env('LANDING_DEMO_PRODUCT_URL') ?: null,
        ],
        // Pavyzdinių galerijų paskyros adreso dalis: jos galerijose širdelės el. pašto neklausia ir niekur nesaugomos.
        'demo_account' => env('LANDING_DEMO_ACCOUNT') ?: null,
        'company_name' => env('LANDING_COMPANY_NAME', 'MB Jodian') ?: null,
        'company_code' => env('LANDING_COMPANY_CODE') ?: null,
        // Buveinės adresas teisiniuose puslapiuose (:address, 24-LEGAL-PROD.md). Tik iš aplinkos.
        'company_address' => env('LANDING_COMPANY_ADDRESS') ?: null,
        'contact_name' => env('LANDING_CONTACT_NAME') ?: null,
        'contact_phone' => env('LANDING_CONTACT_PHONE') ?: null,
        'contact_email' => env('LANDING_CONTACT_EMAIL', 'hello@jodians.com') ?: null,
    ],

];
