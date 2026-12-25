<?php

// Visų albumų eksportas (D-450…D-452, ToS 7.4). JUODRAŠTIS: tekstus parašė modelis, juos peržiūri Sergej (Q-055).
return [
    'link' => 'Atsisiųsti visus albumus', // RU: Скачать все альбомы
    'title' => 'Visų albumų eksportas', // RU: Выгрузка всех альбомов
    'back' => '← Į albumus', // RU: ← К альбомам
    'lead' => 'Visų galerijų originalai ZIP dalimis ir duomenys (albumai, skyriai, failų vardai, svečių atrankos) JSON formatu. RAW failai į eksportą neįeina: juos atsisiųsk iš albumo. Šiukšlinėje esančios galerijos taip pat neįeina: pirma jas atkurk.', // RU: Оригиналы всех галерей частями ZIP и данные (альбомы, разделы, имена файлов, отборы гостей) в JSON. RAW не входят: скачай их из альбома. Галереи из корзины тоже: сначала восстанови.
    'files' => 'Failai', // RU: Файлы
    'new' => 'Naujas eksportas', // RU: Новая выгрузка
    'missing' => 'Ko eksporte nėra', // RU: Чего в выгрузке нет
    'submit' => 'Atsisiųsti visus albumus', // RU: Скачать все альбомы
    'pending' => 'Ruošiame. Kai viskas bus paruošta, parašysime el. paštu – puslapį gali uždaryti.', // RU: Готовим. Когда всё будет готово, напишем на email — страницу можно закрыть.
    'ready' => 'Paruošta. Nuorodos galioja iki :until.', // RU: Готово. Ссылки действуют до …
    'data' => 'Duomenys (JSON)', // RU: Данные (JSON)
    'data_hint' => 'Faile yra svečių el. pašto adresai: saugok jį.', // RU: В файле есть email гостей: храни его аккуратно.
    'download' => 'Atsisiųsti', // RU: Скачать
    'rebuilding' => 'Albumas pasikeitė: jo ZIP ruošiamas iš naujo, dalies nuotraukų čia dar gali nebūti. Atnaujink puslapį vėliau.', // RU: Альбом изменился: ZIP собирается заново, части фото тут может ещё не быть. Обнови страницу позже.
    'blocked' => 'Užblokuota galerija „:title“ į eksportą neįeina.', // RU: Заблокированная галерея в выгрузку не входит.
    'changed' => 'Albumas ką tik pasikeitė, todėl ši dalis nebetinka. Atnaujink puslapį po kelių minučių.', // RU: Альбом только что изменился, эта часть уже не подходит. Обнови страницу через несколько минут.
    'failed' => '„:title“: :count failų nepavyko apdoroti, todėl jų ZIP nėra. Jie išvardyti duomenų faile.', // RU: «…»: столько файлов не удалось обработать, в ZIP их нет. Они перечислены в файле данных.
    'too_soon' => 'Kitą kartą eksporto galėsi paprašyti :date.', // RU: Следующую выгрузку можно запросить …
    'email_required' => 'Pirma reikia el. pašto ir galerijų adreso: be jų galerijos neskelbiamos ir jų ZIP neruošiami.', // RU: Сначала нужны email и адрес галерей: без них галереи не публикуются и ZIP не собираются.
    'mail' => [
        'subject' => 'Tavo albumai paruošti atsisiųsti', // RU: Твои альбомы готовы к скачиванию
        'text' => "Visų albumų eksportas paruoštas. Atsisiųsti gali kabinete iki :until:\n\n:url", // RU: Выгрузка всех альбомов готова. Скачать можно в кабинете до …
    ],
];
