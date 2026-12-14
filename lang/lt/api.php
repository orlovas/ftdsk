<?php

// Lightroom įskiepio API klaidų tekstai (docs/api.md). Juodraštis (Q-055).
return [
    'errors' => [
        'unauthorized' => 'Tokenas negalioja. Sukurk naują ftdsk kabinete, puslapyje „Lightroom“.',
        'not_found' => 'Tokio adreso, albumo ar nuotraukos nėra.',
        'method_not_allowed' => 'Šiuo adresu tokia užklausa negalima.',
        'invalid_request' => 'Netinkama užklausa.',
        'section_exists' => 'Skyrius tokiu pavadinimu jau yra.',
        'rate_limited' => 'Per daug užklausų. Palauk minutę ir bandyk dar kartą.',
    ],
];
