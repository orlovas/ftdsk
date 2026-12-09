<?php

// Tarifo galiojimas (LIM2). Tekstai – juodraštis (Q-055); galutinius lt ir en parašo LIM5.
return [
    'mail' => [
        // RU: «ftdsk+ закончится через :days д.»
        'subject' => 'ftdsk+ baigiasi po :days d.',
        // RU: «Твой ftdsk+ действует до :date.»
        'lead' => 'Tavo ftdsk+ galioja iki :date.',
        // RU: «После этой даты новые файлы грузятся по лимитам бесплатного плана; уже загруженные остаются видимыми.»
        'after' => 'Po šios datos nauji failai bus keliami pagal nemokamo plano ribas: iki :quota originalų ir iki :mb MB vienam failui. Jau įkeltos nuotraukos lieka matomos.',
        // RU: «Если хочешь продолжить или есть вопросы, напиши на :email.»
        'contact' => 'Jei nori tęsti ar turi klausimų, parašyk: :email',
    ],
];
