<?php

// Lightroom įskiepio API klaidų tekstai (docs/api.md). Juodraštis (Q-055).
return [
    'errors' => [
        'unauthorized' => 'Tokenas negalioja. Sukurk naują ftdsk kabinete, puslapyje „Lightroom“.',
        'not_found' => 'Tokio adreso, albumo ar nuotraukos nėra.',
        'method_not_allowed' => 'Šiuo adresu tokia užklausa negalima.',
        'invalid_request' => 'Netinkama užklausa.',
        'section_exists' => 'Skyrius tokiu pavadinimu jau yra.',
        'plan_required' => 'Įkelti per įskiepį galima tik su ftdsk+.',
        'album_blocked' => 'Į užblokuotą galeriją kelti failų negalima.', // RU: В заблокированную галерею загружать файлы нельзя.
        'unsupported_format' => 'Šio formato failų įkelti negalima.',
        'empty_file' => 'Failas tuščias.',
        'file_too_large' => 'Failas per didelis.',
        'quota_exceeded' => 'Paskyroje nebėra vietos.',
        'extension_mismatch' => 'Pakeisti galima tik to paties formato failu.',
        'checksum_mismatch' => 'Saugykloje kitas turinys. Įkelk failą iš naujo.',
        'upload_failed' => 'Failo įkelti nepavyko. Įkelk iš naujo.',
        'storage_unavailable' => 'Saugykla neatsako. Bandyk vėliau.',
        'rate_limited' => 'Per daug užklausų. Palauk minutę ir bandyk dar kartą.',
        // Svečio širdelės galerijoje (docs/favorites.md).
        'email_required' => 'Įrašyk savo el. paštą, kad pažymėtum nuotraukas.',
        'download_email_required' => 'Įrašyk savo el. paštą, kad galėtum atsisiųsti nuotraukas.',
        'download_pin_required' => 'Įvesk PIN, kad galėtum atsisiųsti nuotraukas.', // RU: Введи PIN, чтобы скачать фото.
        'invalid_email' => 'Patikrink el. pašto adresą.',
        'favorites_unavailable' => 'Šioje galerijoje žymėti nuotraukų negalima.',
        'guests_full' => 'Šioje galerijoje nebegalima pridėti naujų svečių. Parašyk fotografui.',
        'list_submitted' => 'Atranka jau pateikta. Ją vėl atverti gali fotografas.',
        'limit_reached' => 'Pažymėta per daug nuotraukų. Nuimk dalį širdelių.',
        'nothing_marked' => 'Pažymėk bent vieną nuotrauką.',
        'no_list' => 'Šiam adresui fotografas atrankos neprašė.',
    ],
];
