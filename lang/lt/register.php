<?php

// Atvira registracija (D-316…D-319, G2). Anglų kalba – lang/en/register.php tais pačiais raktais.
return [
    'title' => 'Registracija', // RU: Регистрация
    'lead' => 'Susikurk paskyrą ir pasirink adresą, kuriuo klientai matys tavo galerijas. Atsiųsime nuorodą el. paštu: ją atidarius paskyra bus patvirtinta.', // RU: Создай аккаунт и выбери адрес, по которому клиенты увидят твои галереи. Пришлём ссылку на email: когда откроешь её, аккаунт подтвердится.
    'email' => 'El. paštas', // RU: Email
    'slug' => 'Adresas', // RU: Адрес
    'slug_hint' => 'Tavo galerijos bus :host/adresas/… Nuo 3 iki 63 ženklų: mažosios lotyniškos raidės, skaitmenys ir brūkšneliai tarp jų. Kai bus paskelbta pirmoji galerija, adreso keisti nebegalėsi.', // RU: Твои галереи будут по адресу :host/адрес/… От 3 до 63 знаков: строчные латинские буквы, цифры и дефисы между ними. Когда будет опубликована первая галерея, адрес менять уже нельзя.
    'slug_taken' => 'Šis adresas užimtas. Jei tai tavo neužbaigta registracija, gauk naują nuorodą per prisijungimo puslapį.', // RU: Этот адрес занят. Если это твоя незавершённая регистрация, получи новую ссылку на странице входа.
    'terms_before' => 'Sutinku su', // RU: Согласен с
    'terms_link' => 'sąlygomis', // RU: условиями
    'submit' => 'Registruotis', // RU: Зарегистрироваться
    'have_account' => 'Jau turi paskyrą? Prisijungti', // RU: Уже есть аккаунт? Войти
    'no_account' => 'Dar neturi paskyros? Užsiregistruok', // RU: Ещё нет аккаунта? Зарегистрируйся
    'error' => [
        'terms' => 'Be sutikimo su sąlygomis užsiregistruoti negalima.', // RU: Без согласия с условиями зарегистрироваться нельзя.
        'expired' => 'Forma pasenusi arba jau išsiųsta. Patikrink duomenis ir spausk „Registruotis“ dar kartą.', // RU: Форма устарела или уже отправлена. Проверь данные и нажми «Registruotis» ещё раз.
        'too_fast' => 'Forma išsiųsta per greitai. Patikrink duomenis ir spausk „Registruotis“ dar kartą.', // RU: Форма отправлена слишком быстро. Проверь данные и нажми «Registruotis» ещё раз.
    ],
    'sent' => [
        'title' => 'Patikrink paštą', // RU: Проверь почту
        'text' => 'Į :email išsiuntėme nuorodą. Atidaryk ją šiame įrenginyje per :minutes min. ir paspausk mygtuką – tada paskyra bus patvirtinta.', // RU: На :email отправили ссылку. Открой её на этом устройстве в течение :minutes мин. и нажми кнопку — тогда аккаунт подтвердится.
        'missing' => 'Laiško nėra? Palauk kelias minutes ir patikrink šlamšto aplanką.', // RU: Письма нет? Подожди несколько минут и проверь папку «спам».
        'again' => 'Įvesti kitą adresą', // RU: Ввести другой адрес
    ],
    'confirm' => [
        'title' => 'Patvirtinti el. paštą?', // RU: Подтвердить email?
        'lead' => 'Paspausk mygtuką: el. paštas :email bus patvirtintas, o šis įrenginys – prijungtas prie naujos paskyros.', // RU: Нажми кнопку: email :email будет подтверждён, а это устройство подключится к новому аккаунту.
        'button' => 'Patvirtinti ir tęsti', // RU: Подтвердить и продолжить
    ],
    'mail' => [
        'subject' => 'Patvirtink el. paštą ftdsk', // RU: Подтверди email в ftdsk
        'lead' => 'Kad užbaigtum registraciją ftdsk, atidaryk šią nuorodą tame įrenginyje, kuriuo naudosiesi:', // RU: Чтобы завершить регистрацию в ftdsk, открой эту ссылку на том устройстве, которым будешь пользоваться:
        'expires' => 'Nuoroda galioja :minutes min. ir tinka vieną kartą.', // RU: Ссылка действует :minutes мин. и работает один раз.
        'ignore' => 'Jei neregistravaisi, nieko daryti nereikia: be šios nuorodos paskyra nebus patvirtinta.', // RU: Если не регистрировался, ничего делать не нужно: без этой ссылки аккаунт не подтвердится.
    ],
    // Administravimo pradžia (E1): eilutės šalia „Reikia dėmesio“.
    'admin' => [
        'registrations_day' => 'Registracijos per 24 val.', // RU: Регистрации за 24 ч
        'registrations_waiting' => 'Registracijos, laukiančios el. pašto patvirtinimo', // RU: Регистрации, ждущие подтверждения email
    ],
];
