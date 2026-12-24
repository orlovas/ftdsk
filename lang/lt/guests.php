<?php

// Kabineto puslapis „Svečiai“. Juodraštis (Q-055).
return [
    'link' => 'Svečiai ir atrankos',
    'title' => 'Svečiai',
    'back' => 'Atgal į galeriją',
    'saved' => 'Išsaugota.',
    'none' => 'Svečių dar nėra: jie atsiras, kai pažymės nuotrauką širdele.',
    'unverified' => 'adresas nepatvirtintas',
    'marked' => 'Pažymėta: :count',
    'marked_of' => 'Pažymėta: :count iš :limit',
    'submitted' => 'Pateikė :when',
    'deleted' => 'Ištrintų nuotraukų: :count',
    'files' => 'Failų vardai',
    'downloaded' => [
        'photo' => 'Atsisiųsta spausdinimui: :count',
        'web' => 'Atsisiųsta telefonui ir socialiniams tinklams: :count',
        'zip' => 'Atsisiuntė ZIP',
        'raw' => 'Atsisiųsta RAW failų: :count',
    ],
    'reopen' => 'Leisti keisti',
    'delete' => 'Ištrinti svečią',
    'delete_warning' => 'Bus ištrintas adresas, širdelės ir atsisiuntimų įrašai. Atkurti negalima.',
    'delete_confirm' => 'Taip, ištrinti',
    'invalid_limit' => 'Nuotraukų skaičius – nuo 1 iki :max.',
    'invalid_instruction' => 'Pastaba – ne ilgesnė kaip :max ženklų.',
    'request' => [
        'title' => 'Paprašyti atrankos',
        'hint' => 'Laiško svečiui nesiunčiame: nusiųsk jam galerijos nuorodą pats ir paprašyk įrašyti šį adresą.',
        'email' => 'Svečio el. paštas',
        'limit' => 'Kiek nuotraukų išsirinkti',
        'instruction' => 'Pastaba svečiui (nebūtina)',
        'save' => 'Išsaugoti',
    ],
    'ask' => [
        'title' => 'Kada klausti svečio el. pašto',
        'entry' => 'Atidarius galeriją',
        'action' => 'Kai pirmą kartą pažymi nuotrauką',
        'download' => 'Prieš bet kokį atsisiuntimą (ir kai pirmą kartą pažymi nuotrauką)',
        'save' => 'Išsaugoti',
    ],
    // Viešosios galerijos širdelės ir svečio el. pašto langas (docs/favorites.md). Juodraštis (Q-055).
    'gallery' => [
        'mark' => 'Pažymėti nuotrauką :number', // RU: Отметить фото :number
        'email_title' => 'Tavo el. paštas', // RU: Твой email
        'email_lead' => 'Įrašyk el. paštą, kad išsaugotum pasirinktas nuotraukas. Adreso netikriname – įvedęs tą patį adresą kitame įrenginyje, matysi tą patį sąrašą.', // RU: Введи email, чтобы сохранить выбранные фото. Адрес не проверяем — введя его на другом устройстве, увидишь тот же список.
        'email_label' => 'El. paštas', // RU: Эл. почта
        'save' => 'Išsaugoti', // RU: Сохранить
        'cancel' => 'Atšaukti', // RU: Отмена
        'change' => ':email · Keisti', // RU: :email · Сменить
        'gone' => 'Nuotraukos nebėra arba ji buvo pakeista. Atnaujinome sąrašą.', // RU: Фото больше нет или оно было заменено. Список обновлён.
        'expired' => 'Puslapis paseno. Atnaujink jį, kad galėtum žymėti toliau.', // RU: Страница устарела. Обнови её, чтобы продолжить отмечать.
        'reload' => 'Atnaujinti puslapį', // RU: Обновить страницу
        'wait' => 'Per daug užklausų. Palauk :seconds s ir bandyk dar kartą.', // RU: Слишком много запросов. Подожди :seconds с и попробуй снова.
        'failed' => 'Nepavyko išsaugoti. Bandyk dar kartą.', // RU: Не удалось сохранить. Попробуй ещё раз.
        'hint' => 'Patikusias nuotraukas pažymėk širdele.', // RU: Отметь понравившиеся фото сердечком.
        'marked' => 'Pažymėta: :count', // RU: Отмечено: :count
        'show_marked' => 'Rodyti pažymėtas', // RU: Показать отмеченные
        'limit_full' => 'Jau pažymėta :limit iš :limit. Nuimk vieną širdelę, kad pažymėtum kitą.', // RU: Уже отмечено :limit из :limit. Сними одно сердечко, чтобы отметить другое.
        'filter_empty' => 'Pažymėtų nuotraukų nėra.', // RU: Отмеченных фото нет.
        'filter_show_all' => 'Rodyti visas', // RU: Показать все
        'counter' => ':count / :limit', // RU: :count / :limit
        'submit' => 'Pateikti', // RU: Отправить
        'submitted' => 'Atranka pateikta. Pakeisti galima, kai fotografas leis.', // RU: Выбор отправлен. Изменить можно, когда фотограф разрешит.
        'submitted_short' => 'Pateikta', // RU: Отправлено
        'submit_title' => 'Pateikti atranką?', // RU: Отправить выбор?
        'submit_lead' => 'Pažymėta :count iš :limit. Pateikus sąrašas bus užrakintas, kol fotografas leis keisti.', // RU: Отмечено :count из :limit. После отправки список будет закрыт, пока фотограф не разрешит изменения.
        'submit_confirm' => 'Taip, pateikti', // RU: Да, отправить
        'download_email_lead' => 'Įrašyk el. paštą, kad galėtum atsisiųsti failus.', // RU: Введи email, чтобы скачать файлы.
        'download' => 'Atsisiųsti', // RU: Скачать
    ],
];
