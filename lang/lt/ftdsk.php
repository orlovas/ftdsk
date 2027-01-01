<?php

// Tekstai – juodraštis, kol jų neperžiūrėjo gimtakalbis (Q-055).

return [

    'brand' => 'ftdsk',

    'nav' => [
        'albums' => 'Albumai',
        'devices' => 'Įrenginiai',
        'billing' => 'Tarifas', // RU: Тариф
        'profile' => 'Profilis',
        'trash' => 'Šiukšlinė', // RU: Корзина
        'account' => 'Paskyra', // RU: Аккаунт
        'dark' => 'Tamsi tema', // RU: Тёмная тема
        'sign_out' => 'Atsijungti', // RU: Выйти
        'pick_album' => 'Pasirinkti albumą', // RU: Выбрать альбом
        'find_album' => 'Ieškoti albumo', // RU: Найти альбом
        'no_album' => 'Tokio albumo nėra.', // RU: Такого альбома нет.
    ],

    'theme' => [
        'label' => 'Tema', // RU: Тема
        'light' => 'Šviesi', // RU: Светлая
        'dark' => 'Tamsi', // RU: Тёмная
    ],

    'home' => [
        'title' => 'Nuotraukų galerijos fotografams',
        // RU: Галереи фото, которыми фотографы делятся с клиентами: просмотр, отбор и скачивание оригиналов. Черновик (Q-055).
        'text' => 'Fotografų nuotraukų galerijos klientams: peržiūra, atsirinkimas ir originalų atsisiuntimas.',
    ],

    // Nuorodų tekstai į /salygos ir /privatumas (kvietimo ir pradiniame puslapyje).
    'legal' => [
        'terms_link' => 'paslaugos sąlygomis', // RU: условиями сервиса
        'and' => 'ir', // RU: и
        'privacy_link' => 'privatumo politika', // RU: политикой приватности
        'terms_title' => 'Paslaugos sąlygos', // RU: Условия сервиса
        'privacy_title' => 'Privatumo politika', // RU: Политика приватности
    ],

    // Pranešimas apie neteisėtą turinį /pranesti (DSA 16 str., D-273). Juodraštis (Q-055); laiško tekstas –
    // 10-LEGAL-PACKAGE 6.5, šablonas A. Kreipiamasi „jūs“, kaip šablonuose: pranešėjas – ne fotografas.
    'report' => [
        'link' => 'Pranešti', // RU: Сообщить о нарушении
        'title' => 'Pranešimas apie neteisėtą turinį', // RU: Сообщение о незаконном контенте
        'lead' => 'Jei ftdsk galerijoje pamatėte neteisėtą turinį, praneškite. Pranešimą išnagrinėsime ir apie sprendimą parašysime nurodytu el. paštu.', // RU: Если увидели в галерее ftdsk незаконный контент — сообщите. Рассмотрим и напишем о решении на указанный email.
        'url' => 'Galerijos ar nuotraukos nuoroda', // RU: Ссылка на галерею или фото
        'category_label' => 'Kas tai per turinys', // RU: Что это за контент
        'category' => [
            'csam' => 'Vaikų seksualinis išnaudojimas', // RU: Сексуальная эксплуатация детей
            'copyright' => 'Pažeistos autorių teisės', // RU: Нарушены авторские права
            'privacy' => 'Pažeistas privatumas (pvz., intymios nuotraukos be sutikimo)', // RU: Нарушена приватность (например, интимные фото без согласия)
            'other' => 'Kita', // RU: Другое
        ],
        'explanation' => 'Kodėl šis turinys neteisėtas', // RU: Почему этот контент незаконен
        'name' => 'Vardas ir pavardė (neprivaloma)', // RU: Имя и фамилия (необязательно)
        'email' => 'El. paštas', // RU: Email
        'email_hint' => 'Privalomas, išskyrus pranešimus apie vaikų seksualinį išnaudojimą.', // RU: Обязателен, кроме сообщений о сексуальной эксплуатации детей.
        'good_faith' => 'Sąžiningai tikiu, kad pranešimo informacija tiksli ir išsami.', // RU: Добросовестно считаю, что информация в сообщении точна и полна.
        'submit' => 'Siųsti pranešimą', // RU: Отправить сообщение
        'sent' => 'Ačiū, pranešimą gavome. Jei nurodėte el. paštą, ten išsiuntėme patvirtinimą.', // RU: Спасибо, сообщение получено. Если указали email — туда отправлено подтверждение.
        'contact' => 'Kitais klausimais: :email.', // RU: По другим вопросам: :email.
        'error' => [
            'url' => 'Įrašykite nuorodą (iki 2048 ženklų).', // RU: Укажите ссылку (до 2048 знаков).
            'category' => 'Pasirinkite, kas tai per turinys.', // RU: Выберите, что это за контент.
            'explanation' => 'Parašykite, kodėl turinys neteisėtas.', // RU: Напишите, почему контент незаконен.
            'explanation_max' => 'Paaiškinimas per ilgas: ne daugiau :max ženklų.', // RU: Объяснение слишком длинное: не больше :max знаков.
            'name' => 'Vardas per ilgas: ne daugiau 200 ženklų.', // RU: Имя слишком длинное: не больше 200 знаков.
            'email' => 'Įrašykite tinkamą el. pašto adresą.', // RU: Укажите корректный email.
            'good_faith' => 'Pažymėkite, kad informacija tiksli ir išsami.', // RU: Отметьте, что информация точна и полна.
            'expired' => 'Forma pasenusi arba jau išsiųsta, pranešimas neišsiųstas. Patikrinkite duomenis ir spauskite „Siųsti pranešimą“ dar kartą.', // RU: Форма устарела или уже отправлена, сообщение не отправлено. Проверьте данные и нажмите «Siųsti pranešimą» ещё раз.
        ],
        // Šablonas B (10-LEGAL-PACKAGE 6.5).
        'decision' => [
            'subject' => 'Sprendimas dėl jūsų pranešimo', // RU: Решение по вашему сообщению
            'actioned' => 'galerija užblokuota', // RU: галерея заблокирована
            'rejected' => 'veiksmų nesiimta', // RU: меры не приняты
            'text' => 'Išnagrinėjome jūsų pranešimą dėl :url. Sprendimas: :decision. Priežastis: :reason. Jei nesutinkate, galite kreiptis į Ryšių reguliavimo tarnybą (skaitmeninių paslaugų koordinatorių) arba į teismą.', // RU: шаблон B
        ],
        'mail' => [
            'subject' => 'Gavome jūsų pranešimą', // RU: Мы получили ваше сообщение
            'received' => 'Gavome jūsų pranešimą dėl turinio adresu :url (:date). Jį išnagrinėsime ir apie sprendimą pranešime šiuo adresu. Paprastai tai užtrunka iki 2 darbo dienų.', // RU: Получили ваше сообщение о контенте по адресу :url (:date). Рассмотрим и сообщим о решении на этот адрес. Обычно до 2 рабочих дней. (шаблон A)
            // Q-098: adresas ne mūsų domeno – laiške be nuorodos.
            'received_external' => 'Gavome jūsų pranešimą dėl jūsų nurodyto turinio (:date). Jį išnagrinėsime ir apie sprendimą pranešime šiuo adresu. Paprastai tai užtrunka iki 2 darbo dienų.', // RU: Получили ваше сообщение об указанном вами контенте (:date). Рассмотрим… (шаблон A без ссылки)
            'signature' => '– ftdsk, MB Jodian', // RU: – ftdsk, MB Jodian
        ],
    ],

    // Operatoriaus blokavimas (D-272). Laiškas – 10-LEGAL-PACKAGE 6.5, šablonas C; „jūs“, kaip šablone.
    'blocked' => [
        'title' => 'Galerija neprieinama', // RU: Галерея недоступна
        'guest' => 'Ši galerija šiuo metu neprieinama.', // RU: Эта галерея сейчас недоступна.
        'owner' => 'Galerija užblokuota :date: svečiai jos nemato, failai neištrinti. Priežastis: :reason. Jei nesutinkate, atsakykite į laišką, kurį gavote, arba parašykite :email.', // RU: Галерея заблокирована :date: гости её не видят, файлы не удалены. Причина: … Если не согласны — ответьте на письмо или напишите на :email.
        'label' => 'Užblokuota', // RU: Заблокировано
        'reason' => ':facts; pagrindas – :basis', // RU: :facts; основание – :basis (шаблон C)
        'upload_forbidden' => 'Į užblokuotą galeriją kelti failų negalima.', // RU: В заблокированную галерею загружать файлы нельзя.
        'mail' => [
            'subject' => 'Jūsų galerija užblokuota', // RU: Ваша галерея заблокирована
            'text' => 'Jūsų galerija „:title“ (:url) užblokuota :date. Ką apribojome: galerija svečiams neprieinama, failai neištrinti. Kodėl: :reason. Sprendimą priėmė žmogus, automatinių priemonių nenaudojome. Jei nesutinkate, atsakykite į šį laišką – peržiūrėsime. Taip pat galite kreiptis į Ryšių reguliavimo tarnybą arba į teismą.', // RU: шаблон C
        ],
    ],

    // Svečio pateikta atranka: laiškas fotografui (F3). Juodraštis (Q-055).
    'favorites' => [
        'mail' => [
            'subject' => 'Svečias pateikė atranką', // RU: Гость отправил отбор
            'text' => 'Galerijoje „:title“ svečias :email pateikė atranką: pažymėta :count iš :limit. Svečio adresas nepatvirtintas. Kabinete: :url', // RU: в галерее гость отправил отбор, адрес не подтверждён
        ],
    ],

    // Paskyros el. pašto keitimas (D-208). Juodraštis (Q-055).
    'email_change' => [
        'confirm' => [
            'title' => 'Pakeisti el. paštą?', // RU: Сменить email?
            'lead' => 'Paskyros el. paštas bus pakeistas į :email. Tuo adresu jungsiesi prie ftdsk.', // RU: Email аккаунта сменится на :email. По нему будешь входить в ftdsk.
            'devices' => 'Visi prijungti įrenginiai bus atjungti: prisijunk iš naujo nauju el. paštu.', // RU: Все устройства будут отключены: войди заново по новому email.
            'button' => 'Pakeisti el. paštą', // RU: Сменить email
        ],
        'done' => [
            'title' => 'El. paštas pakeistas', // RU: Email изменён
            'text' => 'Visi įrenginiai atjungti. Prisijunk nauju el. paštu.', // RU: Все устройства отключены. Войди по новому email.
        ],
        'unusable' => [
            'title' => 'Nuoroda negalioja', // RU: Ссылка недействительна
            'not_found' => 'Tokios nuorodos nėra. Patikrink, ar ji nukopijuota visa.', // RU: Такой ссылки нет.
            'expired' => 'Nuoroda jau panaudota, pakeista naujesne arba baigėsi jos galiojimas.', // RU: Ссылка использована, заменена новой или истекла.
            'taken' => 'Šis el. paštas jau naudojamas, todėl jo nustatyti negalima.', // RU: Этот email уже используется, установить его нельзя.
        ],
        'changed_mail' => [
            'subject' => 'ftdsk paskyros el. paštas pakeistas', // RU: Email аккаунта ftdsk изменён
            'text' => 'Tavo ftdsk paskyros el. paštas pakeistas į kitą adresą, o visi prijungti įrenginiai atjungti.', // RU: Email твоего аккаунта ftdsk изменён на другой адрес, все устройства отключены.
            'help' => 'Jei to nedarei, nedelsdamas atsakyk į šį laišką.', // RU: Если это не ты — сразу ответь на это письмо.
        ],
        'mail' => [
            'subject' => 'Patvirtink naują ftdsk el. paštą', // RU: Подтверди новый email в ftdsk
            'lead' => 'ftdsk paskyros el. paštą prašoma pakeisti į šį adresą. Kad patvirtintum, atidaryk nuorodą:', // RU: Email аккаунта ftdsk просят сменить на этот адрес. Чтобы подтвердить, открой ссылку:
            'expires' => 'Nuoroda galioja :hours val. ir tinka vieną kartą.', // RU: Ссылка действует :hours ч и одноразовая.
            'ignore' => 'Jei to neprašei, nieko daryti nereikia: be patvirtinimo el. paštas nepasikeis.', // RU: Если не просил — ничего делать не нужно: без подтверждения email не сменится.
        ],
    ],

    'invite' => [
        'title' => 'Pakvietimas į ftdsk',
        'lead' => 'Paspausk mygtuką, ir šis įrenginys bus prijungtas prie tavo paskyros. Registracijos formos nėra.',
        'button' => 'Pradėti',
        // Juodraštis (Q-055). RU: По этому адресу вы будете входить на другом устройстве и получать письма об окончании ftdsk+.
        'email_hint' => 'Šiuo adresu prisijungsi kitame įrenginyje ir gausi laiškus apie ftdsk+ pabaigą.',
        // Juodraštis (Q-055).
        'terms' => 'Spausdamas „Pradėti“ sutinki su',
        'devices_left' => 'Šią nuorodą dar galima panaudoti įrenginiuose: :count.',
        'computer_hint' => 'Nuotraukas patogiau kelti iš kompiuterio. Tą pačią nuorodą gali atidaryti ir ten.',

        'unusable' => [
            'title' => 'Pakvietimas negalioja',
            'not_found' => 'Tokio pakvietimo nėra. Patikrink, ar nuoroda nukopijuota visa.',
            'expired' => 'Pakvietimo galiojimas baigėsi. Paprašyk naujos nuorodos.',
            'exhausted' => 'Ši nuoroda jau panaudota visuose leidžiamuose įrenginiuose. Atšauk vieną iš jų skiltyje „Įrenginiai“ arba paprašyk naujos nuorodos.',
            'email_login' => 'Į šią paskyrą jau prisijungta el. paštu, todėl pakvietimo nuoroda nebegalioja. Naują įrenginį prijunk el. paštu.',
        ],

        'in_app' => [
            'title' => 'Atidaryk nuorodą naršyklėje',
            'text' => '„Instagram“ ir „Messenger“ atidaro nuorodas savo lange, kuriame prisijungimas neišlieka. Nukopijuok nuorodą ir atidaryk ją „Safari“ arba „Chrome“.',
        ],
    ],

    'auth' => [
        'required' => [
            'title' => 'Reikia prisijungti',
            'text' => 'Šis įrenginys neprijungtas prie paskyros. Atidaryk savo pakvietimo nuorodą arba prisijunk el. paštu.',
        ],
    ],

    // Prisijungimas naujame įrenginyje nuoroda iš laiško (D-073).
    'login' => [
        'title' => 'Prisijungimas',
        'link' => 'Prisijungti el. paštu',
        'lead' => 'Įvesk el. paštą, kurį nurodei ftdsk. Atsiųsime nuorodą, kuri prijungs šį įrenginį prie paskyros.',
        'send' => 'Siųsti nuorodą',
        'sent' => [
            'title' => 'Patikrink paštą',
            'text' => 'Jei :email – ftdsk paskyros adresas, ten išsiuntėme prisijungimo nuorodą. Atidaryk ją šiame įrenginyje per :minutes min.',
            'missing' => 'Laiško nėra? Palauk kelias minutes ir patikrink šlamšto aplanką.',
            'again' => 'Įvesti kitą adresą',
        ],
        'confirm' => [
            'title' => 'Prisijungti šiame įrenginyje?',
            'lead' => 'Paspausk mygtuką, ir šis įrenginys bus prijungtas prie paskyros :email.',
            'button' => 'Prisijungti',
            'replaces' => 'Paskyroje gali būti ne daugiau kaip :max įrenginiai, todėl bus atjungtas seniausiai naudotas: :device (paskutinį kartą :when).',
        ],
        'unusable' => [
            'title' => 'Nuoroda negalioja',
            'not_found' => 'Tokios nuorodos nėra. Patikrink, ar ji nukopijuota visa.',
            'expired' => 'Nuoroda jau panaudota arba baigėsi jos galiojimas.',
            'again' => 'Gauti naują nuorodą',
        ],
        'mail' => [
            'subject' => 'Prisijungimas prie ftdsk',
            'lead' => 'Kad prisijungtum prie ftdsk, atidaryk šią nuorodą tame įrenginyje, kurį nori prijungti:',
            'expires' => 'Nuoroda galioja :minutes min. ir tinka vieną kartą.',
            'ignore' => 'Jei prisijungti neprašei, nieko daryti nereikia: be šios nuorodos niekas neprisijungs.',
        ],
    ],

    // Albumo būsenos: tie patys žodžiai visur (D-123).
    'status' => [
        'uploading' => 'Keliama',
        'processing' => 'Apdorojama',
        'ready' => 'Paruošta',
        'two_copies' => 'Dvi kopijos',
    ],

    'albums' => [
        'title' => 'Albumai',
        'empty' => 'Pirmasis albumas', // RU: Первый альбом
        'empty_lead' => 'Įkelk nuotraukas ir nusiųsk klientui nuorodą.', // RU: Загрузи фото и отправь клиенту ссылку.
        // Visi albumai šiukšlinėje. Juodraštis (Q-055).
        'none' => 'Albumų nėra', // RU: Альбомов нет
        'none_lead' => 'Tavo albumai šiukšlinėje, juos dar galima atkurti.', // RU: Твои альбомы в корзине, их ещё можно восстановить.
        'none_trash' => 'Atidaryti šiukšlinę', // RU: Открыть корзину
        'new' => 'Naujas albumas',
        'untitled' => 'Albumas :date',
        'usage' => 'Užimta :used iš :limit.',
        'usage_unlimited' => 'Užimta :used. Vietos limito nėra.',
        'published' => 'Paskelbta',
        // F2: nuotraukų trynimas. Juodraštis (Q-055).
        'photos' => [
            'title' => 'Nuotraukos', // RU: Фото
            'confirm' => 'Suprantu: pažymėtos nuotraukos dings iš galerijos.', // RU: Понимаю: отмеченные фото исчезнут из галереи.
            'delete' => 'Ištrinti pažymėtas', // RU: Удалить отмеченные
            'deleted' => 'Ištrinta nuotraukų: :count', // RU: Удалено фото: :count
            'none_selected' => 'Nepažymėta nė viena nuotrauka.', // RU: Не отмечено ни одно фото.
            'not_confirmed' => 'Pažymėk, kad supranti.', // RU: Отметь, что понимаешь.
            'empty' => 'Čia atsiras paruoštos nuotraukos.', // RU: Здесь появятся готовые фото.
        ],
        // Albumo ekranas. Juodraštis (Q-055).
        'nav' => [
            'access' => 'Prieiga ir PIN', // RU: Доступ и PIN
            'trash' => 'Ištrintos nuotraukos', // RU: Удалённые фото
        ],
        'screen' => [
            'back' => '← Albumai', // RU: ← Альбомы
            'open_guest' => 'Atidaryti kaip svečias', // RU: Открыть как гость
            'add' => 'Pridėti nuotraukų', // RU: Добавить фото
            'add_short' => 'Pridėti', // RU: Добавить
            'all' => 'Visos', // RU: Все
            'all_photos' => 'Visos nuotraukos', // RU: Все фото
            'no_section' => 'Be skyriaus', // RU: Без раздела
            'processing' => 'Ruošiama: :count.', // RU: Готовится: :count.
            'guests' => 'Svečių atrankos', // RU: Выбор гостей
            'choosing' => 'Dar renkasi', // RU: Ещё выбирает
            'marked_by' => 'Pažymėjo :email', // RU: Отметил :email
            'guest_empty' => 'Šis svečias dar nieko nepažymėjo.', // RU: Гость ещё ничего не отметил.
            'settings' => 'Nustatymai', // RU: Настройки
            'change' => 'Keisti', // RU: Изменить
            'show' => 'Rodyti', // RU: Показать
            'raw_none' => 'Neįkelta', // RU: Не загружено
            'raw_count' => 'Įkelta: :count', // RU: Загружено: :count
            'text_copied' => 'Tekstas nukopijuotas.', // RU: Текст скопирован.
            'names_copied' => 'Failų vardai nukopijuoti.', // RU: Имена файлов скопированы.
            'copy' => 'Kopijuoti', // RU: Копировать
            'copy_names' => 'Kopijuoti failų vardus', // RU: Копировать имена файлов
            'size' => 'Dydis', // RU: Размер
            'share' => 'Bendrinti', // RU: Поделиться
            'view' => 'Rodinys', // RU: Вид
            'selected' => 'Pažymėta: :count', // RU: Выделено: :count
            'delete' => 'Ištrinti', // RU: Удалить
            'clear' => 'Nuimti žymėjimą', // RU: Снять выделение
            'order' => 'Tvarka', // RU: Порядок
            'to_section' => 'Į skyrių…', // RU: В раздел…
            'to_section_title' => 'Perkelti į skyrių', // RU: Переместить в раздел
            'new_section' => 'Naujas skyrius', // RU: Новый раздел
            'move' => 'Perkelti', // RU: Переместить
            'section_invalid' => 'Skyriaus pavadinimas – ne ilgesnis nei :max ženklų, be „/“ ir „\\“.', // RU: Название раздела не длиннее :max символов, без «/» и «\».
            'moved' => 'Perkelta nuotraukų: :count', // RU: Перемещено фото: :count
            'already_there' => 'Šios nuotraukos jau tame skyriuje.', // RU: Эти фото уже в этом разделе.
            'cover_changed' => 'Viršelis pakeistas.', // RU: Обложка изменена.
            'viewer' => 'Nuotraukos peržiūra', // RU: Просмотр фото
            'send' => 'Nusiųsti klientui', // RU: Отправить клиенту
            'mark' => 'Žymėti', // RU: Выделить
            'done' => 'Baigti', // RU: Готово
            'copy_client_text' => 'Kopijuoti tekstą klientui', // RU: Копировать текст клиенту
        ],
        // F3: šiukšlinė (D-358). Juodraštis (Q-055); be daugiskaitos formų.
        'trash' => [
            'title' => 'Šiukšlinė', // RU: Корзина
            'empty' => 'Šiukšlinė tuščia.', // RU: Корзина пуста.
            'lead' => 'Atkurti galima dienų: :days. Po to ištrinama visam laikui.', // RU: Дней на восстановление: :days. Потом стирается навсегда.
            'albums' => 'Galerijos', // RU: Галереи
            'open' => 'Peržiūrėti', // RU: Посмотреть
            'until' => 'Atkurti galima iki :date', // RU: Можно восстановить до :date
            'until_short' => 'iki :date', // RU: до :date
            'restore' => 'Atkurti', // RU: Восстановить
            'restore_selected' => 'Atkurti pažymėtas', // RU: Восстановить отмеченные
            'photos_restored' => 'Atkurta nuotraukų: :count', // RU: Восстановлено фото: :count
            'none_selected' => 'Nepažymėta nė viena nuotrauka.', // RU: Не отмечено ни одно фото.
            'no_space' => 'Netelpa į vietos limitą. Atlaisvink vietos ir bandyk dar kartą.', // RU: Не помещается в лимит. Освободи место и попробуй снова.
            'in_album' => 'Ištrintų nuotraukų: :count', // RU: Удалённых фото: :count
            'delete_album' => 'Ištrinti galeriją', // RU: Удалить галерею
            'delete_lead' => 'Galerija iškart nebebus matoma. Dienų, per kurias ją galima atkurti: :days. Po to ji ištrinama visam laikui.', // RU: Галерея сразу перестанет быть видна. Дней на восстановление: :days. Потом она стирается навсегда.
            'confirm' => 'Suprantu: klientai nebematys šios galerijos.', // RU: Понимаю: клиенты перестанут видеть эту галерею.
            'not_confirmed' => 'Pažymėk, kad supranti.', // RU: Отметь, что понимаешь.
            'album_trashed' => 'Galerija „:title“ perkelta į šiukšlinę.', // RU: Галерея «:title» перемещена в корзину.
            'album_restored' => 'Galerija „:title“ atkurta.', // RU: Галерея «:title» восстановлена.
        ],
        // F1: pavadinimas ir data. Juodraštis (Q-055).
        'details' => [
            'title' => 'Pavadinimas ir data', // RU: Название и дата
            'name' => 'Galerijos pavadinimas', // RU: Название галереи
            'date' => 'Fotosesijos data', // RU: Дата съёмки
            'address' => 'Galerijos adresas nesikeis, klientui išsiųsta nuoroda veiks.', // RU: Адрес галереи не изменится, отправленная клиенту ссылка будет работать.
            'save' => 'Išsaugoti', // RU: Сохранить
            'saved' => 'Išsaugota.', // RU: Сохранено.
            'title_invalid' => 'Įrašyk pavadinimą, ne ilgesnį nei :max ženklų.', // RU: Введите название не длиннее :max символов.
            'date_invalid' => 'Data neteisinga.', // RU: Неверная дата.
        ],
        // Juodraštis (Q-055): be daugiskaitos formų, kad nereikėtų linksniuoti.
        'problems' => 'Neapdorotų nuotraukų: :count',
        'column' => [
            'cover' => 'Viršelis',
            'title' => 'Pavadinimas',
            'date' => 'Data',
            'photos' => 'Nuotraukos',
            'status' => 'Būsena',
            'access' => 'Prieiga',
        ],
        // D-367: nuotraukų tvarka galerijoje.
        'order' => [
            'title' => 'Nuotraukų tvarka', // RU: Порядок фото
            'lead' => 'Taip nuotraukas matys svečiai. Nuotraukos be fotografavimo laiko rikiuojamos pagal vardą ir rodomos pabaigoje.', // RU: Так фото увидят гости. Фото без времени съёмки идут по имени в конце.
            'mode' => [
                'time' => 'Pagal fotografavimo laiką', // RU: По времени съёмки
                'name' => 'Pagal failo vardą', // RU: По имени файла
                'manual' => 'Rankinė', // RU: Вручную
            ],
            'sections' => 'Skyrių tvarka', // RU: Порядок разделов
            'up' => 'Aukštyn', // RU: Вверх
            'down' => 'Žemyn', // RU: Вниз
            'save' => 'Išsaugoti', // RU: Сохранить
            'here' => 'Rikiuoti čia', // RU: Упорядочить здесь
            'photos' => 'Rankinė nuotraukų tvarka', // RU: Ручной порядок фото
            'photos_lead' => 'Pažymėtos nuotraukos keliamos į savo skyriaus pradžią arba pabaigą. Tą patį gali padaryti ir albumo ekrane.', // RU: Отмеченные фото переносятся в начало или конец своего раздела. То же можно сделать и на экране альбома.
            'to_start' => 'Į pradžią', // RU: В начало
            'to_end' => 'Į pabaigą', // RU: В конец
            'pick' => 'Pažymėk bent vieną nuotrauką.', // RU: Отметь хотя бы одно фото
            'saved' => 'Išsaugota.', // RU: Сохранено
            'invalid' => 'Pasirink tvarką iš sąrašo.', // RU: Выбери порядок из списка
        ],
    ],

    // Fotografo ekranas: kaip svečiai atidaro galeriją (D-131, D-132, D-139).
    'access' => [
        'title' => 'Prieiga prie galerijos',
        'link' => 'Prieiga: :mode',
        'back' => '← Į albumą',
        'current' => 'Dabar: :mode.',
        'mode' => [
            'open' => 'Atvira',
            'password' => 'Su slaptažodžiu',
            'closed' => 'Uždaryta',
            'temporary' => 'Laikinas slaptažodis',
        ],
        'hint' => [
            'open' => 'Galeriją mato kiekvienas, kas turi nuorodą.',
            'password' => 'Galerija atsidaro įvedus slaptažodį. Svečiai gali atsisiųsti nuotraukas.',
            'closed' => 'Svečiai mato pranešimą, kad galerija uždaryta.',
            'temporary' => 'Pavyzdžiui, parodyti darbus būsimiems klientams: tik peržiūra, be atsisiuntimo. Pasibaigus terminui galerija užsidaro.',
        ],
        'state' => [
            'no_password' => 'Slaptažodis nenustatytas, todėl svečiams galerija uždaryta.',
            'valid_until' => 'Laikinas slaptažodis galioja iki :date.',
            'expired' => 'Laikinas slaptažodis nebegalioja, todėl svečiams galerija uždaryta.',
        ],
        'password' => 'Slaptažodis',
        'temporary_password' => 'Laikinas slaptažodis',
        'days' => 'Kiek dienų galioja nuo išsaugojimo',
        'kept' => 'Slaptažodis nustatytas. Palik laukelį tuščią, kad liktų tas pats. Įvedus naują, svečiams reikės įvesti naująjį.',
        'save' => 'Išsaugoti',
        'saved' => 'Išsaugota.',
        'mode_invalid' => 'Pasirink, kaip svečiai atidaro galeriją.',
        'password_required' => 'Įvesk slaptažodį.',
        'password_length' => 'Slaptažodis turi būti nuo :min iki :max ženklų.',
        'password_bytes' => 'Slaptažodis per ilgas: jaustukai ir kiti ypatingi ženklai užima daugiau vietos.',
        'password_common' => 'Šis slaptažodis per dažnas – pasirink kitą.', // RU: Этот пароль слишком частый — выбери другой.
        'days_invalid' => 'Įvesk dienų skaičių nuo 1 iki :max.',
    ],

    // Fotografo ekranas: kuri nuotrauka yra galerijos viršelis (D-121).
    'cover' => [
        'title' => 'Galerijos viršelis',
        'link' => 'Viršelio nuotrauka',
        'lead' => 'Paspausk nuotrauką, kad ji taptų viršeliu. Nuotraukų tvarka galerijoje nesikeis.',
        'state' => [
            'default' => 'Dabar viršelis – pirmoji nuotrauka.',
            'chosen' => 'Dabar viršelis – tavo pasirinkta nuotrauka.',
            'waiting' => 'Pasirinkta nuotrauka dabar nerodoma (pavyzdžiui, dar ruošiama), todėl viršelis – pirmoji nuotrauka.',
        ],
        'reset' => 'Grąžinti pirmąją nuotrauką',
        'mark' => 'Viršelis',
        'saved' => 'Išsaugota.',
        'empty' => 'Viršelį galėsi pasirinkti, kai bent viena nuotrauka bus paruošta.',
        'empty_chosen' => 'Pasirinkimas išsaugotas, bet šiuo metu nė viena nuotrauka nerodoma.',
        'invalid' => 'Šios nuotraukos viršeliu pasirinkti negalima: svečiai jos nemato.',
        'editor' => [
            'phone' => 'Telefonas', // RU: Телефон
            'desktop' => 'Kompiuteris', // RU: Компьютер
            'for_phone' => 'Telefonui', // RU: Для телефона
            'for_desktop' => 'Kompiuteriui', // RU: Для компьютера
            'whole' => 'Visa nuotrauka', // RU: Всё фото
            'fill' => 'Per visą ekraną', // RU: На весь экран
            'zoom' => 'Mastelis', // RU: Масштаб
            'hint_fill' => 'Tempk nuotrauką, kad parinktum kadrą. Originalas nesikeičia.', // RU: Перетащи фото, чтобы выбрать кадр. Оригинал не меняется.
            'hint_whole' => 'Nuotrauka matoma visa. Originalas nesikeičia.', // RU: Фото видно целиком. Оригинал не меняется.
            'approx' => 'Peržiūra apytikslė: svečių ekranai skiriasi.', // RU: Предпросмотр приблизительный: экраны гостей различаются.
            'frame' => ':screen: tempk nuotrauką arba naudok rodykles', // RU: :screen: перетащи фото или используй стрелки
            'clear' => 'Atstatyti', // RU: Сбросить
            'save' => 'Išsaugoti', // RU: Сохранить
        ],
    ],

    // Fotografo adreso dalis ({slug}.ftd.sk arba ftdsk.com/{slug}): klaidos komandoje „ftdsk:invite“, registracijoje ir adreso keitime kabinete.
    'slug' => [
        'length' => 'Adreso dalis turi būti nuo :min iki :max ženklų.',
        'format' => 'Adreso dalyje gali būti tik mažosios lotyniškos raidės, skaitmenys ir brūkšneliai tarp jų.',
        'reserved' => 'Šis žodis rezervuotas sistemai.',
        'taken' => 'Tokia adreso dalis jau užimta.',
        'missing' => 'Nenurodytas --slug: be adreso dalies ši paskyra negalės skelbti galerijų.',

        // Fotografo adreso keitimas kabinete (D-346).
        'placeholder' => 'adresas', // RU: адрес
        'change_title' => 'Adresas', // RU: Адрес
        'change_lead' => 'Tavo galerijos pasiekiamos adresu :address/… Adresą gali pakeisti, kol nepaskelbei nė vienos galerijos.', // RU: Твои галереи доступны по адресу :address/… Адрес можно изменить, пока ты не опубликовал ни одной галереи.
        'change_label' => 'Adreso dalis', // RU: Часть адреса
        'change_hint' => 'Nuo :min iki :max ženklų: mažosios raidės be diakritikų, skaitmenys ir brūkšneliai tarp jų. Kai bus paskelbta pirma galerija, adreso keisti nebegalėsi. Senas adresas atsilaisvina iškart.', // RU: От :min до :max знаков: строчные латинские буквы, цифры и дефисы между ними. Когда будет опубликована первая галерея, менять адрес уже нельзя. Старый адрес освобождается сразу.
        'change_warning' => 'Pakeitus adresą, anksčiau išduotos nuorodos nustos veikti.', // RU: После смены адреса выданные раньше ссылки перестанут работать.
        'change_save' => 'Išsaugoti adresą', // RU: Сохранить адрес
        'change_saved' => 'Adresas pakeistas.', // RU: Адрес изменён.
        'change_locked' => 'Adreso keisti nebegalima: jau paskelbta galerija, o jos nuoroda galėjo patekti klientams.', // RU: Адрес больше менять нельзя: галерея уже опубликована, а её ссылка могла попасть клиентам.
        'change_same' => 'Tai jau tavo adresas.', // RU: Это уже твой адрес.
    ],

    'email' => [
        'label' => 'El. paštas',
        'hint' => 'Galerijos bus paskelbtos, kai nurodysi el. paštą. Jo prireiks prisijungimui kitame įrenginyje.',
        'save' => 'Išsaugoti',
        'invalid' => 'Įvesk tinkamą el. pašto adresą.',
        'taken' => 'Šis el. paštas jau naudojamas.',
    ],

    // Fotografo duomenys, kuriuos svečiai mato galerijos pabaigoje (D-121) ir fotografo puslapyje.
    'profile' => [
        'title' => 'Profilis',
        // Juodraštis (Q-055): „lead“, „display_name_hint“, „page“.
        'lead' => 'Šiuos duomenis svečiai mato kiekvienos tavo galerijos pabaigoje ir tavo fotografo puslapyje. Visi laukeliai neprivalomi.', // RU: Эти данные гости видят в конце каждой твоей галереи и на твоей странице фотографа. Все поля необязательны.
        'page' => 'Tavo puslapis:', // RU: Твоя страница:
        'display_name' => 'Vardas arba studijos pavadinimas',
        'display_name_hint' => 'Jei tuščia, rodoma tavo galerijos adreso dalis, o fotografo puslapio nėra.', // RU: Если пусто, показывается часть адреса галереи, а страницы фотографа нет.
        'website' => 'Svetainė',
        'website_hint' => 'Pavyzdžiui, https://tavosvetaine.lt',
        'instagram' => 'Instagram',
        'instagram_hint' => 'Tik paskyros vardas, be @ ir be nuorodos.',
        'booking' => 'Nuoroda fotosesijai užsakyti',
        'booking_hint' => 'Svetainės puslapis arba forma. Svečiai ją atidaro mygtuku „Užsisakyti fotosesiją“.',
        // Nuoroda į adreso keitimą. Juodraštis (Q-055).
        'address' => 'Galerijų adresas', // RU: Адрес галерей
        // Paskyros kalba. Juodraštis (Q-055). „Language“ ir „English“ – kad pasirinkimą rastų ir lietuviškai neskaitantis.
        'locale' => 'Kalba / Language', // RU: Язык / Language
        'locale_hint' => 'Tavo kabinetui, ftdsk laiškams ir galerijos nuorodos peržiūrai žinutėse. Galerijos kalbą svečiai pasirenka patys.', // RU: Для твоего кабинета, писем ftdsk и превью ссылки на галерею в мессенджерах. Язык галереи гости выбирают сами.
        'locale_names' => [
            'lt' => 'Lietuvių', // RU: Литовский
            'en' => 'English', // RU: English
        ],
        'locale_invalid' => 'Pasirink kalbą iš sąrašo.', // RU: Выбери язык из списка.
        'save' => 'Išsaugoti',
        'saved' => 'Išsaugota.',
        'display_name_invalid' => 'Įvesk ne ilgesnį kaip :max ženklų vardą vienoje eilutėje.',
        'website_invalid' => 'Įvesk svetainės adresą, pavyzdžiui, https://tavosvetaine.lt',
        'instagram_invalid' => 'Įvesk tik Instagram paskyros vardą: raides, skaitmenis, taškus ir pabraukimus.',
        'booking_invalid' => 'Įvesk nuorodą į puslapį, pavyzdžiui, https://tavosvetaine.lt/uzsakymas. El. paštas ir telefono numeris netinka.',
    ],

    // Rekomendacijos nuoroda profilyje. Atlygio nėra, todėl jo nežadame. Juodraštis (Q-055).
    'referral' => [
        'title' => 'Rekomendacijos nuoroda', // RU: Реферальная ссылка
        'lead' => 'Pasidalink ja su kolegomis fotografais. Jei kas nors užsiregistruos per šią nuorodą, matysime, kad atėjo nuo tavęs.', // RU: Поделись ею с коллегами-фотографами. Если кто-то зарегистрируется по этой ссылке, мы увидим, что он пришёл от тебя.
        'copy' => 'Kopijuoti', // RU: Копировать
        'copied' => 'Nukopijuota', // RU: Скопировано
        'copy_manually' => 'Adresas pažymėtas – nukopijuok jį pats.', // RU: Адрес выделен — скопируй его сам.
    ],

    'upload' => [
        'title' => 'Naujas albumas',
        'album_link' => 'Albumo nuotraukos ir nustatymai', // RU: Фото и настройки альбома
        'drop' => 'Nutempk čia aplanką su nuotraukomis',
        'drop_more' => 'Nori pridėti ar pakeisti nuotraukų? Nutempk aplanką dar kartą – bus įkelti tik nauji ir pakeisti failai.',
        'hint' => 'Tinka JPG, HEIC, PNG, TIFF ir GIF failai iki :mb MB.',
        'pick' => 'Pasirinkti aplanką',
        'pick_files' => 'Pasirinkti failus',
        'meter' => 'Įkėlimo eiga',
        'count' => ':done iš :total',
        'checking' => 'Tikrinama, ką reikia įkelti…',
        'keep_open' => 'Neuždaryk šio lango, kol įkėlimas baigsis. Nutrūkus ryšiui, įkėlimas tęsis nuo tos pačios vietos.',
        'done' => 'Visos nuotraukos įkeltos.',
        'done_with_problems' => 'Įkėlimas baigtas, bet ne visi failai įkelti. Sąrašas žemiau.',
        'nothing_new' => 'Naujų ar pakeistų failų nėra – viskas jau įkelta.',
        'offline' => 'Nėra interneto ryšio. Įkėlimas tęsis pats, kai ryšys atsiras.',
        'resume' => 'Įkėlimas nebaigtas. Nutempk tą patį aplanką dar kartą – bus įkelti tik trūkstami failai.',
        'problems' => 'Failai, kurių įkelti nepavyko',
        'reason' => [
            'type' => 'netinkamas failo tipas',
            'size' => 'failas didesnis nei :mb MB',
            'empty' => 'tuščias failas',
            'failed' => 'įkelti nepavyko, nutempk failą dar kartą',
            'retrying' => 'nepavyksta įkelti, bandoma dar kartą',
            'quota' => 'netelpa į paskyros limitą',
            'busy' => 'tuo pačiu vardu dar keliamas kitas failas, nutempk dar kartą, kai įkėlimas baigsis', // RU: с этим именем ещё грузится другой файл, перетащи ещё раз после загрузки
            'different' => 'NEĮKELTA: tokiu vardu jau yra kitas failas. Pervadink šį failą ir įkelk dar kartą', // RU: НЕ загружен: под этим именем уже есть другой файл. Переименуй этот файл и загрузи ещё раз
            'unverified' => 'NEĮKELTA: nepavyko perskaityti failo, nutempk jį dar kartą', // RU: НЕ загружен: не удалось прочитать файл, перетащи его ещё раз
        ],
        // D-357: tuo pačiu vardu jau yra kitas failas.
        'choice' => [
            'title' => 'Tokiu vardu galerijoje jau yra nuotraukų: :count', // RU: В галерее уже есть фото с таким именем: :count
            'hint' => 'Palikus abi, naujosios gaus priesagą „ (2)“. Pakeitus svečiai matys tik naujas.', // RU: «Оставить оба» — новые получат « (2)». «Заменить» — гости увидят только новые.
            'keep' => 'Palikti abi', // RU: Оставить обе
            'replace' => 'Pakeisti senąsias', // RU: Заменить старые
            'skip' => 'Šių neįkelti', // RU: Эти не загружать
        ],
        'quota' => 'Nuotraukos netelpa į paskyros limitą (:limit). Užimta :used, bandoma įkelti :requested.',
        'quota_trash' => 'Nuotraukos netelpa: kartu su šiukšline galima laikyti iki :limit. Dabar yra :used, bandoma įkelti :requested. Ištrintos nuotraukos vietą atlaisvina po :days d.', // RU: Не помещается: вместе с корзиной можно хранить до :limit. Сейчас :used, загружается :requested. Удалённые фото освобождают место через :days дн.
        'too_many' => 'Aplanke per daug failų: daugiausia :max.',
        'server_down' => 'Serveris neatsako. Bandoma dar kartą – skirtuko neuždaryk.',
        'error' => 'Įvyko klaida. Perkrauk puslapį ir pabandyk dar kartą.',
    ],

    'share_window' => [
        'title' => 'Bendrinti galeriją', // RU: Поделиться галереей
        'who' => 'Kas gali atidaryti', // RU: Кто может открыть
        'password' => 'Slaptažodis', // RU: Пароль
        'temporary' => 'Laikinas', // RU: Временный
        'copy' => 'Kopijuoti', // RU: Копировать
        'as_guest' => 'Kaip svečias', // RU: Как гость
        'all' => 'Visi prieigos nustatymai', // RU: Все настройки доступа
        'saved' => 'Išsaugota.', // RU: Сохранено.
        'failed' => 'Nepavyko išsaugoti. Patikrink ryšį ir bandyk dar kartą.', // RU: Не удалось сохранить. Проверьте связь и попробуйте ещё раз.
        'expired' => 'Puslapis paseno: perkrauk jį ir bandyk dar kartą.', // RU: Страница устарела: перезагрузите её и попробуйте ещё раз.
        'ask' => 'Klausti el. pašto', // RU: Спрашивать email
    ],

    // Įkėlimo ekranas: galerijos adresas ir tekstas klientui (D-074, D-122).
    'share' => [
        'link' => 'Galerijos adresas',
        'copy_link' => 'Kopijuoti nuorodą',
        'client_text' => 'Tekstas klientui',
        'copy_text' => 'Kopijuoti tekstą',
        'add_email' => 'Nurodyti el. paštą',
        'copying' => [
            'copied' => 'Nukopijuota.',
            'copy_manually' => 'Nepavyko nukopijuoti. Tekstas pažymėtas, nukopijuok pats.',
        ],
        'state' => [
            'preparing' => 'Galerija dar nepaskelbta, nuoroda kol kas neveikia. Siųsk ją, kai čia pamatysi „Galerija paskelbta“.',
            'preparing_closed' => 'Galerija dar nepaskelbta, o svečiams ji uždaryta, todėl nuoroda neveikia. Pakeisk prieigą, jei nori ją parodyti.',
            'published' => 'Galerija paskelbta, nuoroda veikia.',
            'empty' => 'Nuoroda dar neveikia: galerija bus paskelbta, kai joje bus nuotraukų.',
            'empty_needs_email' => 'Nuoroda dar neveikia: galerija bus paskelbta, kai joje bus nuotraukų ir nurodysi el. paštą.',
            'incomplete' => 'Galerija paskelbta, bet ne visos nuotraukos paruoštos: dalies jų svečiai nemato.',
            'updating' => 'Galerija paskelbta, bet naujos ar pakeistos nuotraukos dar ruošiamos: svečiai jas pamatys po apdorojimo.',
            'needs_email' => 'Nuoroda dar neveikia: galerija bus paskelbta, kai nurodysi el. paštą.',
            'closed' => 'Galerija paskelbta, bet svečiams dabar uždaryta. Pakeisk prieigą, jei nori ją parodyti.',
            'nothing_to_show' => 'Galerija neskelbiama: nė vienos nuotraukos nepavyko įkelti ar apdoroti.',
            'no_address' => 'Šiai paskyrai dar nepriskirtas galerijos adresas, todėl galerija neskelbiama.',
        ],
        // Fotografas siunčia klientui; raktas – prieigos režimas (AccessMode).
        'message' => [
            'open' => "Sveiki! Nuotraukų galerija:\n:url\n\nAtidarę nuotrauką, galite ją išsaugoti.",
            'password' => "Sveiki! Nuotraukų galerija:\n:url\n\nGalerija apsaugota slaptažodžiu, jį atsiųsiu atskirai. Atidarę nuotrauką, galite ją išsaugoti.",
            'temporary' => "Sveiki! Nuotraukų galerija peržiūrai:\n:url\n\nSlaptažodį atsiųsiu atskirai. Galerija atidaryta iki :date.",
        ],
        'message_pin' => 'Atsisiuntimui reikės PIN, jį atsiųsiu atskirai.', // RU: Для скачивания нужен PIN, пришлю отдельно.
    ],

    'gallery' => [
        'raw' => [
            'lead' => 'Originalūs kameros failai. Pasirink tuščią aplanką – visi failai bus atsisiųsti į jį.',
            'start' => 'Atsisiųsti visus į aplanką',
            'unsupported' => 'RAW atsisiųsti galima tik kompiuteriu, naršyklėje Chrome arba Edge.',
            'count' => ':done iš :total',
            'checking' => 'Gaunamas sąrašas…',
            'downloading' => 'Siunčiama. Neuždaryk šio lango.',
            'retrying' => 'Ryšys nutrūko, bandoma dar kartą…',
            'offline' => 'Nėra interneto ryšio. Atsisiuntimas tęsis pats.',
            'done' => 'Visi failai atsisiųsti.',
            'done_with_problems' => 'Baigta, bet ne visi failai atsisiųsti. Sąrašas žemiau.',
            'exists' => 'aplanke jau yra kitas failas tokiu vardu',
            'failed' => 'atsisiųsti nepavyko, pasirink tą patį aplanką dar kartą',
            'disk' => 'Nepavyko įrašyti į diską. Patikrink laisvą vietą ir pasirink tą patį aplanką dar kartą.',
            'error' => 'Įvyko klaida. Perkrauk puslapį ir pasirink tą patį aplanką dar kartą.',
            'unwritable' => 'nepavyko įrašyti šio failo į aplanką',
            'pending' => 'Atsisiųsta. Dar tikrinama failų: :count – po kelių minučių pasirink tą patį aplanką dar kartą.',
            'empty' => 'RAW failų dar nėra.',
        ],
        'empty' => 'Šioje galerijoje nuotraukų dar nėra.',
        'count' => ':count nuotrauka|:count nuotraukos|:count nuotraukų',
        'photo' => 'Nuotrauka :number',
        'sections' => 'Skyriai', // RU: Разделы
        // Telefone ant viršelio: nuoroda į galerijos pradžią. Juodraštis (Q-055).
        'to_photos' => 'Nuotraukos ↓', // RU: Фото ↓
        'by' => 'Fotografas: :name',
        'instagram' => 'Instagram: @:name',
        'book' => 'Užsisakyti fotosesiją',
        'position' => ':number / :count',
        'back' => '← Visos nuotraukos',
        'previous' => '← Ankstesnė',
        'next' => 'Kita →',
        'neighbours' => 'Kitos nuotraukos',
        // D-283: du atsisiuntimai, pavadinti pagal paskirtį: originalas ir sumažinta kopija. Juodraštis (Q-055).
        'save' => 'Spausdinimui', // RU: Для печати
        'save_web' => 'Telefonui ir socialiniams tinklams', // RU: Для телефона и соцсетей
        // Kompiuteryje – prieš abi nuorodas.
        'download_lead' => 'Atsisiųsti:', // RU: Скачать:
        'saving' => 'Ruošiama…',
        'save_ready' => 'Paruošta. Bakstelėk dar kartą',
        // Telefone abu atsisiuntimai – po vienu mygtuku, lape iš apačios. Juodraštis (Q-055).
        'download_menu' => 'Atsisiųsti',
        'download_cancel' => 'Atšaukti',
        // D-078: skaidrių peržiūra svečio galerijoje. Juodraštis (Q-055).
        'slideshow' => [
            'start' => 'Peržiūrėti', // RU: Смотреть (слайдшоу)
            'title' => 'Skaidrių peržiūra', // RU: Слайдшоу
            'close' => 'Uždaryti', // RU: Закрыть
            'pause' => 'Pristabdyti', // RU: Пауза
            'play' => 'Tęsti', // RU: Продолжить
            'controls' => 'Peržiūros valdymas', // RU: Управление слайдшоу
            'interval' => 'Laikas tarp nuotraukų', // RU: Интервал между фото
            'seconds' => ':seconds s', // RU: :seconds с
            'scope' => 'Ką rodyti', // RU: Что показывать
            'all' => 'Visa galerija', // RU: Вся галерея
            'section' => 'Šis skyrius', // RU: Этот раздел
            'error' => 'Nepavyko įkelti nuotraukos.', // RU: Не удалось загрузить фото.
        ],
        // Po el. pašto lauku. „text“ ir „more“ – iš duomenų tvarkymo sutarties, 6.2 p.: žodžių nekeisti.
        'email_note' => [
            'text' => 'Tavo el. paštą matys tik šios galerijos fotografas. ftdsk jo nenaudoja kitiems tikslams ir laiškų tau nesiunčia.', // RU: Твой email увидит только фотограф этой галереи. ftdsk не использует его для других целей и писем тебе не шлёт.
            'more' => 'Daugiau – :privacy.', // RU: Подробнее — в [политике приватности].
            'privacy' => 'privatumo politikoje', // RU: в политике приватности
        ],
        // Galerijos nuoroda telefono meniu; be meniu ji kopijuojama (zip.copied). Juodraštis (Q-055).
        'share' => [
            'start' => 'Bendrinti', // RU: Поделиться
        ],
        'zip' => [
            // Ir vienos nuotraukos lape: ten po dydžio eina dar svoris.
            'note_original' => 'originalas', // RU: оригинал
            'note_web' => ':size px', // RU: :size px
            'phone_hint' => 'Archyvą patogiau atsisiųsti kompiuteryje.', // RU: Архив удобнее скачать на компьютере.
            'copy' => 'Kopijuoti nuorodą', // RU: Скопировать ссылку
            'copied' => 'Nuoroda nukopijuota', // RU: Ссылка скопирована
            'started' => 'Atsisiuntimas pradėtas', // RU: Скачивание начато
            'again' => 'Atsisiųsti dar kartą', // RU: Скачать ещё раз
            'size' => 'Nuotraukų dydis', // RU: Размер фотографий
            'single' => 'ZIP archyvas',
            'part' => ':number dalis iš :count',
            'download' => 'Atsisiųsti',
            'waiting' => 'Dar ruošiama. Puslapis atsinaujins pats, galima užsukti ir vėliau.',
        ],
        'locked' => [
            'lead' => 'Galerija apsaugota slaptažodžiu. Jį žino fotografas.',
            'label' => 'Slaptažodis',
            'submit' => 'Atidaryti',
            'wrong' => 'Slaptažodis neteisingas.',
            'too_many' => 'Per daug bandymų. Bandyk dar kartą po :minutes min.',
        ],
        'pin' => [
            // Atsisiuntimo PIN (D-446…D-449).
            'lead' => 'Kad atsisiųstum nuotraukas, įvesk PIN. Jį žino fotografas.', // RU: Чтобы скачать фото, введи PIN. Его знает фотограф.
            'label' => 'PIN',
            'submit' => 'Tęsti', // RU: Продолжить
            'wrong' => 'PIN neteisingas.', // RU: PIN неверный.
            'too_many' => 'Per daug bandymų. Bandyk dar kartą po :minutes min.', // RU: Слишком много попыток. Повтори через … мин.
            'web' => 'Atsisiųsti telefonui ir socialiniams tinklams be PIN', // RU: Скачать для телефона и соцсетей без PIN
            // PIN langas (pin.js).
            'title' => 'Atsisiuntimo PIN', // RU: PIN для скачивания
            'download' => 'Atsisiųsti', // RU: Скачать
            'checking' => 'Tikrinama…', // RU: Проверяем…
            'failed' => 'Nepavyko patikrinti. Pabandyk dar kartą.', // RU: Не получилось проверить. Попробуй ещё раз.
            'expired' => 'Puslapis paseno. Atnaujink jį ir įvesk PIN dar kartą.', // RU: Страница устарела. Обнови её и введи PIN ещё раз.
            'both_title' => 'Prieš atsisiunčiant', // RU: Перед скачиванием
            'still_open' => 'Galeriją gali žiūrėti toliau.', // RU: Галерею можно смотреть дальше.
            'ready_title' => 'Nuotrauka paruošta', // RU: Фото готово
            'ready_photo' => ':number nuotrauka, spausdinimui', // RU: Фото …, для печати
            'ready_save' => 'Išsaugoti', // RU: Сохранить
            'close' => 'Uždaryti', // RU: Закрыть
        ],
        'closed' => 'Galerija uždaryta: fotografas jos dabar nerodo.',
        'locale' => [
            'label' => 'Kalba',
            'lt' => 'LT',
            'en' => 'EN',
        ],
        // Atrinktų nuotraukų ir skyriaus atsisiuntimas telefone ir naršyklės ZIP (D-442, D-361, D-446, D-447). Juodraštis (Q-055).
        'selection' => [
            'title_favorites' => 'Atsisiųsti pažymėtas', // RU: Скачать отмеченные
            'title_section' => 'Atsisiųsti skyrių „:name“', // RU: Скачать раздел «:name»
            'count_only' => ':count nuotr.', // RU: :count фото
            'summary' => ':count nuotr. · :size', // RU: :count фото · :size
            'batches' => ':count dal.: :ranges', // RU: :count пач.: :ranges
            'original_note' => ':label · :size', // RU: :label · :size
            'web_note' => ':px px · :size', // RU: :px px · :size
            'prepare' => 'Paruošti :range', // RU: Подготовить :range
            'save' => 'Išsaugoti :range', // RU: Сохранить :range
            'retry' => 'Pakartoti :range', // RU: Повторить :range
            'progress' => 'Ruošiama :done / :total…', // RU: Готовим :done / :total…
            'progress_btn' => 'Ruošiama…', // RU: Готовим…
            'progress_note' => 'Neuždaryk lango, kol nuotraukos ruošiamos.', // RU: Не закрывай окно, пока фото готовятся.
            'ready_meta' => ':range paruošta (:size)', // RU: :range готово (:size)
            'ready_note' => 'Bakstelėk „Išsaugoti :range“, kad atidarytum telefono meniu ir įrašytum į „Nuotraukas“.', // RU: Нажми «Сохранить :range», чтобы открыть меню телефона и сохранить в «Фото».
            'saved_batch' => ':range perduota.', // RU: :range передано.
            'done' => 'Viskas paruošta.', // RU: Всё готово.
            'wait' => 'Per daug užklausų. Laukiama :seconds s…', // RU: Слишком много запросов. Ждём :seconds с…
            'failed' => 'Nepavyko paruošti šios dalies. Bandyk dar kartą.', // RU: Не удалось подготовить эту пачку. Попробуй ещё раз.
            'share_failed' => 'Nepavyko atidaryti telefono meniu. Bandyk dar kartą.', // RU: Не удалось открыть меню телефона. Попробуй ещё раз.
            'skipped' => 'Dalis failų čia nepalaikomi ir praleisti (:count).', // RU: Часть файлов здесь не поддерживается и пропущена (:count).
            'all_skipped' => 'Nė vienas šios dalies failas čia nepalaikomas.', // RU: Ни один файл из этой пачки здесь не поддерживается.
            'web_unavailable' => 'Šiam pasirinkimui web dydžio nėra. Parinktas originalas.', // RU: Для этого выбора нет web-размера. Выбран оригинал.
            'empty' => 'Čia nėra nuotraukų atsisiųsti.', // RU: Здесь нет фото для скачивания.
            'expired' => 'Puslapis paseno. Atnaujink jį.', // RU: Страница устарела. Обнови её.
            'zip_prepare' => 'Atsisiųsti ZIP', // RU: Скачать ZIP
            'zip_save' => 'Išsaugoti ZIP', // RU: Сохранить ZIP
            'zip_save_part' => 'Išsaugoti ZIP :number iš :count', // RU: Сохранить ZIP :number из :count
            'zip_ready_note' => 'Pasirink, kur išsaugoti ZIP failą.', // RU: Выбери, куда сохранить ZIP-файл.
            'zip_part_ready_meta' => 'ZIP :number iš :count paruoštas (:size)', // RU: ZIP :number из :count готов (:size)
            'zip_part_ready_note' => 'Spausk mygtuką, kad pradėtum atsisiųsti ZIP failą.', // RU: Нажми кнопку, чтобы начать скачивание ZIP-файла.
            'zip_part' => 'ZIP :number iš :count', // RU: ZIP :number из :count
            'zip_parts' => ':count ZIP dal.', // RU: :count ч. ZIP
            'zip_part_note' => 'Archyvas padalytas į :count dal., kad naršyklė galėtų jį išsaugoti.', // RU: Архив разбит на :count ч., чтобы браузер смог его сохранить.
            'zip_part_saved' => 'ZIP :number iš :count pradėtas siųsti.', // RU: ZIP :number из :count начал скачиваться.
            'zip_saved' => 'ZIP (:size) pradėtas siųsti.', // RU: ZIP (:size) начал скачиваться.
            'zip_parts_done' => 'Visos ZIP dalys paruoštos.', // RU: Все части ZIP готовы.
            'zip_retry' => 'Pakartoti ZIP', // RU: Повторить ZIP
            'zip_retry_part' => 'Pakartoti ZIP :number iš :count', // RU: Повторить ZIP :number из :count
            'zip_failed' => 'Nepavyko sukurti ZIP. Bandyk dar kartą.', // RU: Не удалось создать ZIP. Попробуй ещё раз.
        ],
    ],

    'devices' => [
        'title' => 'Įrenginiai',
        'lead' => 'Įrenginiai, prijungti prie tavo paskyros.',
        // Juodraštis (Q-055).
        'idle_note' => 'Įrenginys, kuriuo nesinaudojama :days d., atjungiamas automatiškai.', // RU: Устройство, которым не пользуются :days дн., отключается автоматически.
        // Juodraštis (Q-055). Q-136: įrenginio atjungimas Lightroom tokenų neatšaukia; po tekstu – nuoroda „Lightroom“.
        'tokens_note' => 'Atjungus įrenginį, Lightroom tokenai neatšaukiami. Juos atšauk puslapyje', // RU: При отключении устройства токены Lightroom не отзываются. Отзови их на странице [Lightroom].
        'current' => 'Šis įrenginys', // RU: Это устройство
        'others' => 'Kiti įrenginiai', // RU: Другие устройства
        'unknown' => 'Nežinomas įrenginys',
        'last_seen' => 'Paskutinį kartą matytas :when',
        'revoke' => 'Atšaukti',
    ],

    // Juodraštis (Q-055). Užklausų riba (429): pasirašytų nuorodų, kvietimo ir prisijungimo adresai;
    // taip pat 403/404 puslapiai (įskaitant svečio galerijos maršrutus).
    'errors' => [
        'forbidden' => [
            'title' => 'Prieiga uždrausta',
            'text' => 'Šio puslapio atidaryti negalima.',
        ],
        'not_found' => [
            'title' => 'Puslapis nerastas',
            'text' => 'Tokio adreso nėra arba galerija neberodoma.',
        ],
        'too_many_requests' => [
            'title' => 'Per daug užklausų',
            'text' => 'Palauk minutę ir bandyk dar kartą.',
        ],
        'expired' => [
            'title' => 'Puslapis paseno', // RU: страница устарела
            'text' => 'Grįžk atgal, atnaujink puslapį ir bandyk dar kartą.', // RU: вернись назад, обнови страницу и попробуй ещё раз
        ],
        'server_error' => [
            'title' => 'Kažkas nepavyko', // RU: что-то не получилось
            'text' => 'Klaida mūsų pusėje. Pabandyk dar kartą po kelių minučių.', // RU: ошибка на нашей стороне, попробуй через несколько минут
        ],
    ],

    // RAW (D-352). Juodraštis (Q-055).
    'raw' => [
        'guests' => [
            'title' => 'Svečiams', // RU: Гостям
            'label' => 'Leisti galerijos svečiams atsisiųsti RAW',
            'hint' => 'Veikia tik galerijose su nuolatiniu slaptažodžiu.',
            'save' => 'Išsaugoti',
            'saved' => 'Išsaugota.',
            'link' => 'Nuoroda svečiams',
        ],
        'upload' => [
            'stopped' => 'Įkėlimas nutrūko: ne visi failai įkelti. Pasirink tą patį aplanką dar kartą.',
            'busy' => 'Šie failai nepridėti: dar keliami ankstesni. Įkelk juos, kai įkėlimas baigsis.',
            'hint' => 'Nutempk aplanką su RAW failais arba pasirink jį. Tinka kameros RAW iki :mb MB ir .xmp.',
            'count' => ':done iš :total',
            'checking' => 'Tikrinama, ką reikia įkelti…',
            'uploading' => 'Keliama',
            'keep_open' => 'Neuždaryk šio lango, kol įkėlimas baigsis. Nutrūkus ryšiui, įkėlimas tęsis pats.',
            'offline' => 'Nėra interneto ryšio. Įkėlimas tęsis pats, kai ryšys atsiras.',
            'done' => 'Visi failai įkelti.',
            'done_with_problems' => 'Įkėlimas baigtas, bet ne visi failai įkelti. Sąrašas žemiau.',
            'nothing_new' => 'Naujų failų nėra – viskas jau įkelta.',
            'comparing' => 'Tikrinama, ar jau įkelti failai sutampa: :done iš :total', // RU: Проверяем, совпадают ли уже загруженные файлы: :done из :total
            'done_unchecked' => 'Ne visi failai patikrinti – neištrink jų iš kortelės. Sąrašas žemiau.', // RU: Не все файлы проверены — не стирай их с карты. Список ниже.
            'nothing_found' => 'Tarp pasirinktų nėra RAW failų.',
            'skipped' => 'Praleista ne RAW failų: :count',
            'refresh' => 'Atnaujinti sąrašą',
            'server_down' => 'Serveris neatsako. Bandoma dar kartą – skirtuko neuždaryk.',
            'error' => 'Įvyko klaida. Perkrauk puslapį ir pasirink tą patį aplanką dar kartą.',
            'too_many' => 'Aplanke per daug failų: daugiausia :max.',
            'reason' => [
                'type' => 'netinkamas failo tipas',
                'size' => 'failas per didelis',
                'empty' => 'tuščias failas',
                'name' => 'per ilgas failo vardas',
                'failed' => 'įkelti nepavyko, pasirink aplanką dar kartą',
                'rejected' => 'nepriimta, pasirink aplanką dar kartą',
                'different' => 'NEĮKELTA: tokiu vardu ir dydžiu jau įkeltas kitas failas. Įdėk šį (su jo .xmp) į poaplankį ir pasirink aplanką dar kartą', // RU: НЕ загружен: под этим именем и размером уже загружен другой файл. Положи этот (вместе с его .xmp) в подпапку и выбери папку ещё раз
                'unverified' => 'NEĮKELTA: nepavyko perskaityti failo, pasirink aplanką dar kartą', // RU: НЕ загружен: не удалось прочитать файл, выбери папку ещё раз
                'unchecked' => 'NEPATIKRINTA: toks vardas ir dydis jau yra, bet turinys dar nesulygintas. Pasirink aplanką vėliau', // RU: НЕ проверено: такое имя и размер уже есть, но содержимое ещё не сверено. Выбери папку позже
            ],
        ],
        'link' => 'RAW failai',
        'files' => 'Įkelti failai', // RU: Загруженные файлы
        'title' => 'RAW failai',
        'usage' => 'Užimta :used iš :limit',
        'erase_after' => 'ftdsk+ baigėsi. :date ištrinsime šiuos RAW failus – atsisiųsk juos iki tol.',
        'empty' => 'RAW failų šioje galerijoje nėra.',
        'refused' => 'Šie failai neįkelti: tai ne RAW arba įkėlimas nutrūko. Pasirink aplanką dar kartą.',
        'confirm' => 'Suprantu: pažymėti failai bus perkelti į šiukšlinę.',
        'not_confirmed' => 'Pažymėk, kad supranti.',
        'none_selected' => 'Nepažymėtas nė vienas failas.',
        'delete_selected' => 'Ištrinti pažymėtus',
        'deleted' => 'Į šiukšlinę perkelta failų: :count. Atkurti galima dienų: :days.',
        'restored' => 'Atkurta failų: :count',
        'in_album' => 'Ištrintų RAW failų: :count', // RU: Удалённых RAW: :count
        'no_space' => 'Netelpa į RAW failų vietos limitą: ji skaičiuojama atskirai nuo nuotraukų. Atlaisvink RAW vietos ir bandyk dar kartą.',
        'plus_only' => 'RAW failai įeina tik į ftdsk+.',
        'quota' => 'RAW failai netelpa į limitą (:limit). Užimta :used, bandoma įkelti :requested.',
    ],
];
