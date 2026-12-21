<?php

// Tarifo galiojimas (LIM2). Tekstus patvirtino Sergej (2026-12-18).
return [
    'mail' => [
        // RU: «ftdsk+ закончится через :days д.»
        'subject' => 'ftdsk+ baigiasi po :days d.',
        // RU: «Твой ftdsk+ действует до :date.»
        'lead' => 'Tavo ftdsk+ galioja iki :date.',
        // RU: «После этой даты новые файлы грузятся по лимитам бесплатного плана; уже загруженные остаются видимыми.»
        'after' => 'Po šios datos nauji failai bus keliami pagal nemokamo plano ribas: iki :quota originalų ir iki :mb MB vienam failui. Jau įkeltos nuotraukos lieka matomos.',
        // RU: «ftdsk+ закончился»
        'subject_ended' => 'ftdsk+ baigėsi',
        // RU: «Твой ftdsk+ закончился :date.»
        'lead_ended' => 'Tavo ftdsk+ baigėsi :date.',
        // RU: «Теперь новые файлы грузятся по лимитам бесплатного плана…; уже загруженные остаются видимыми.»
        'after_ended' => 'Dabar nauji failai keliami pagal nemokamo plano ribas: iki :quota originalų ir iki :mb MB vienam failui. Jau įkeltos nuotraukos lieka matomos.',
        // RU: «Продолжить ftdsk+: :url»
        'pay' => 'Tęsti ftdsk+: :url',
        // RU: «Если хочешь продолжить или есть вопросы, напиши на :email.»
        'contact' => 'Jei nori tęsti ar turi klausimų, parašyk: :email',
        // RU: «RAW-файлы из этих галерей будем хранить ещё :days дн. после окончания плана, потом удалим. Скачай их:»
        'raw' => 'RAW failus iš šių galerijų saugosime dar :days d. po plano pabaigos, paskui ištrinsime. Atsisiųsk juos:',
    ],
    'raw_mail' => [
        // RU: «RAW-файлы будут удалены через :days дн.»
        'subject' => 'RAW failai bus ištrinti po :days d.',
        // RU: «Твой ftdsk+ закончился. :date удалим RAW-файлы из этих галерей (фотографии остаются):»
        'lead' => 'Tavo ftdsk+ baigėsi. :date ištrinsime RAW failus iš šių galerijų (nuotraukos lieka):',
        // RU: «Чтобы сохранить, скачай на компьютере в Chrome или Edge: галерея → «RAW failai». Либо вернись на ftdsk+.»
        'how' => 'Kad neprarastum, atsisiųsk juos kompiuteryje per Chrome ar Edge: galerija → „RAW failai“. Arba grįžk į ftdsk+.',
    ],
];
