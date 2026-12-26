<?php

// Administravimo sąsajos tekstai (ADR-B17, D-210). Lietuviškas tekstas – juodraštis (Q-055).
// Prie kiekvienos eilutės – komentaras // RU: … (vertimas Sergej).

return [
    'login' => [
        'title' => 'Administravimas', // RU: Администрирование
        'email' => 'El. paštas', // RU: Эл. почта
        'password' => 'Slaptažodis', // RU: Пароль
        'code' => 'Kodas iš programėlės', // RU: Код из приложения
        'submit' => 'Prisijungti', // RU: Войти
        'failed' => 'Prisijungti nepavyko. Patikrinkite duomenis arba pabandykite vėliau.', // RU: Войти не удалось. Проверьте данные или попробуйте позже.
    ],
    'nav' => [
        'home' => 'Pradžia', // RU: Главная
        'accounts' => 'Paskyros', // RU: Аккаунты
        'invites' => 'Kvietimai', // RU: Приглашения
        'albums' => 'Albumai', // RU: Альбомы
        'photos' => 'Nuotraukos', // RU: Фото
        'jobs' => 'Užduotys', // RU: Задачи
        'zip' => 'ZIP', // RU: ZIP
        'accounting' => 'Buhalterija', // RU: Бухгалтерия
        'log' => 'Žurnalas', // RU: Журнал
        'reports' => 'Pranešimai', // RU: Жалобы (DSA)
    ],
    'home' => [
        'title' => 'Administravimas', // RU: Администрирование
        'attention' => 'Reikia dėmesio', // RU: Требует внимания
        'failed_jobs' => 'Nepavykusios užduotys', // RU: Сбойные задачи
        'photos_failed' => 'Nepavykusios nuotraukos', // RU: Фото со статусом failed
        'photos_rejected' => 'Atmestos nuotraukos', // RU: Отклонённые фото (rejected)
        'photos_stuck' => 'Užstrigusios nuotraukos', // RU: Застрявшие фото
        'zip_building_long' => 'Ilgai statomos ZIP dalys', // RU: Долго собираемые ZIP-части
        'zip_stale' => 'Pasenusios ZIP dalys', // RU: Устаревшие ZIP-части (stale)
        'invites_expiring' => 'Greitai besibaigiantys kvietimai', // RU: Приглашения, истекающие в ближайшие 7 дней
        'reports_new' => 'Nauji pranešimai apie turinį', // RU: Новые жалобы на контент
        'queues' => 'Eilių gylis', // RU: Глубина очередей
        'queues_empty' => 'Tuščios eilės', // RU: Очереди пусты
    ],
    'albums' => [
        'title' => 'Albumai', // RU: Альбомы
        'column' => [
            'account' => 'Paskyra', // RU: Аккаунт
            'title' => 'Pavadinimas', // RU: Название
            'state' => 'Būsena', // RU: Состояние
            'photos' => 'Nuotraukos', // RU: Фото по статусам
            'published' => 'Paskelbta', // RU: Опубликован
            'trashed' => 'Šiukšlinėje', // RU: В корзине
            'access' => 'Prieiga', // RU: Режим доступа
            'epoch' => 'Epocha', // RU: Эпоха
            'created' => 'Sukurta', // RU: Создан
        ],
        // Nuotraukų skaičių eilutė: paruoštos be antros kopijos ir nepavykusios/atmestos.
        'unarchived' => 'Be kopijos', // RU: Без копии
        'problem' => 'Problemos', // RU: Проблемы
    ],
    'accounts' => [
        'title' => 'Paskyros', // RU: Аккаунты
        'column' => [
            'slug' => 'Adresas', // RU: Адрес (slug)
            'email' => 'El. paštas', // RU: Эл. почта
            'plan' => 'Planas', // RU: План
            'size' => 'Originalai, GB', // RU: Оригиналы, ГБ
            'albums' => 'Albumai', // RU: Число альбомов
            'devices' => 'Įrenginiai', // RU: Активные устройства
            'last_visit' => 'Paskutinis apsilankymas', // RU: Последний визит
        ],
    ],
    'account' => [
        'title' => 'Paskyra', // RU: Аккаунт
        'albums' => 'Albumai', // RU: Альбомы
        'invites' => 'Kvietimai', // RU: Приглашения
        'devices' => 'Įrenginiai', // RU: Устройства
        'device' => [
            'agent' => 'Įrenginys', // RU: Устройство (user agent)
            'last_seen' => 'Paskutinį kartą matytas', // RU: Последний визит
            'revoked' => 'Atšauktas', // RU: Отозван
            'idle' => 'Nebegalioja (nenaudotas)', // RU: Больше не действует (не использовался)
        ],
    ],
    'invites' => [
        'title' => 'Kvietimai', // RU: Приглашения
        'column' => [
            'account' => 'Paskyra', // RU: Аккаунт
            'plan' => 'Planas', // RU: План
            'status' => 'Būsena', // RU: Статус
            'devices' => 'Įrenginiai užimta / daugiausia', // RU: Устройства занято/максимум
            'expires' => 'Galioja iki', // RU: Действует до
            'created' => 'Sukurta', // RU: Создано
        ],
        'new' => 'Naujas kvietimas', // RU: Новое приглашение
    ],
    // W3: kvietimo išdavimas (D-209), kaip komanda ftdsk:invite.
    // Antraštė – invites.new, plano ir galiojimo žodžiai – invites.column.*.
    'issue' => [
        'days' => 'Galioja dienų', // RU: Действует дней
        'days_hint' => 'Tuščia – :default d. Daugiausia :max d.', // RU: Пусто – :default дн. Максимум :max дн.
        'slug' => 'Adreso dalis', // RU: Часть адреса (slug)
        'slug_hint' => ':address/… Vėliau pakeisti negalima. Be jos paskyra negalės skelbti galerijų.', // RU: :address/… Позже изменить нельзя. Без неё аккаунт не сможет публиковать галереи.
        'slug_placeholder' => '{adreso dalis}', // RU: {часть адреса}
        'submit' => 'Išduoti kvietimą', // RU: Выдать приглашение
        'done' => 'Kvietimas išduotas', // RU: Приглашение выдано
        'link' => 'Nuoroda', // RU: Ссылка
        'link_once' => 'Nuoroda rodoma tik dabar: niekur nesaugoma ir vėliau jos parodyti nebus galima. Nukopijuokite ir išsiųskite fotografui.', // RU: Ссылка показана только сейчас: нигде не хранится и позже её показать будет нельзя. Скопируйте и отправьте фотографу.
        'back' => 'Į kvietimų sąrašą', // RU: К списку приглашений
    ],
    // W4: prisijungimo nuoroda į išsaugotą paskyros el. paštą (D-204).
    'login_link' => [
        'title' => 'Prisijungimo nuoroda', // RU: Ссылка для входа
        'hint' => 'Laiškas su nuoroda išeis paskyros el. paštu. Nuoroda galioja :minutes min.', // RU: Письмо со ссылкой уйдёт на эл. почту аккаунта. Ссылка действует :minutes мин.
        'submit' => 'Išsiųsti nuorodą', // RU: Выслать ссылку
        'sent' => 'Laiškas su prisijungimo nuoroda įdėtas į siuntimo eilę.', // RU: Письмо со ссылкой для входа поставлено в очередь отправки.
        'no_email' => 'Paskyra neturi el. pašto: nuorodos siųsti nėra kur.', // RU: У аккаунта нет эл. почты: ссылку отправить некуда.
        'too_many' => 'Šiai paskyrai nuorodų per daug. Pabandykite po :minutes min.', // RU: Для этого аккаунта слишком много ссылок. Попробуйте через :minutes мин.
    ],
    // Albumo kortelė (R2).
    'album' => [
        'title' => 'Albumas', // RU: Альбом
        'reports' => 'Pranešimai apie šį albumą', // RU: Жалобы на этот альбом
    ],
    // Operatoriaus blokavimas (D-272). Priežastis eina fotografui (DSA 17 str.) ir pranešėjui.
    'block' => [
        'title' => 'Blokavimas', // RU: Блокировка
        'hint' => 'Galerija taps svečiams neprieinama, niekas neištrinama. Fotografas gaus laišką su faktais ir pagrindu, pranešėjas – tik su pagrindu.', // RU: Галерея станет недоступна гостям, ничего не удаляется. Фотограф и заявитель получат письмо с этой причиной.
        'facts' => 'Faktai ir aplinkybės', // RU: Факты и обстоятельства
        'basis' => 'Pagrindas (pvz., neteisėtas turinys pagal … arba sąlygų skyrius „Kas negalima“)', // RU: Основание (незаконный контент по … или раздел условий «Kas negalima»)
        'facts_required' => 'Įrašykite faktus ir aplinkybes (iki :max ženklų).', // RU: Укажите факты и обстоятельства (до :max знаков).
        'basis_required' => 'Įrašykite pagrindą (iki :max ženklų).', // RU: Укажите основание (до :max знаков).
        'submit' => 'Užblokuoti galeriją', // RU: Заблокировать галерею
        'blocked_since' => 'Užblokuota nuo :date.', // RU: Заблокировано с :date.
        'unblock' => 'Nuimti blokavimą', // RU: Снять блокировку
        'not_blocked' => 'Neužblokuota.', // RU: Не заблокировано.
    ],
    // Pranešimai apie turinį (DSA, D-273).
    'reports' => [
        'title' => 'Pranešimai apie turinį', // RU: Жалобы на контент
        'card_title' => 'Pranešimas apie turinį', // RU: Жалоба на контент
        'urgent' => 'skubu', // RU: срочно
        'open_album' => 'Atidaryti albumą', // RU: Открыть альбом
        'column' => [
            'received' => 'Gautas', // RU: Получено
            'category' => 'Kategorija', // RU: Категория
            'status' => 'Būsena', // RU: Статус
            'album' => 'Albumas', // RU: Альбом
            'open' => 'Pranešimas', // RU: Жалоба
        ],
        'field' => [
            'received' => 'Gautas', // RU: Получено
            'category' => 'Kategorija', // RU: Категория
            'status' => 'Būsena', // RU: Статус
            'url' => 'Nuoroda', // RU: Ссылка
            'album' => 'Albumas', // RU: Альбом
            'photo' => 'Nuotrauka', // RU: Фото
            'name' => 'Pranešėjo vardas', // RU: Имя заявителя
            'email' => 'Pranešėjo el. paštas', // RU: Email заявителя
            'good_faith' => 'Patvirtino sąžiningumą', // RU: Подтвердил добросовестность
            'decided' => 'Sprendimas priimtas', // RU: Решение принято
            'decided_by' => 'Sprendė administratorius', // RU: Решил администратор
            'explanation' => 'Kodėl turinys neteisėtas', // RU: Почему контент незаконен
            'decision_note' => 'Sprendimo pastaba', // RU: Заметка к решению
        ],
    ],
    // W5a: el. pašto keitimas (D-208).
    'email_change' => [
        'title' => 'Pakeisti el. paštą', // RU: Сменить email
        'hint' => 'Nuoroda bus išsiųsta tik naujam adresui ir galios :hours val. El. paštas pasikeis, kai fotografas ją atidarys ir patvirtins; tada visi įrenginiai bus atjungti, o senas adresas gaus pranešimą.', // RU: Ссылка уйдёт только на новый адрес и действует :hours ч. Email сменится, когда фотограф откроет и подтвердит; все устройства будут отключены, старый адрес получит уведомление.
        'new_email' => 'Naujas el. paštas', // RU: Новый email
        'submit' => 'Siųsti patvirtinimo nuorodą', // RU: Отправить ссылку подтверждения
        'sent' => 'Patvirtinimo nuoroda išsiųsta naujam adresui. Ankstesnė nuoroda nebegalioja.', // RU: Ссылка отправлена на новый адрес. Прежняя ссылка больше не действует.
    ],
    // LIM3: paskyros sąlygos (D-326).
    'terms' => [
        'title' => 'Paskyros sąlygos', // RU: Условия аккаунта
        'hint' => 'Tuščias laukas – galioja tarifas. Sutarta riba pakeičia tarifo skaičių tiksliai ir iškart; nieko netrinama, sumažinta apimtis stabdo tik naujus failus. Įrenginių riba galioja prisijungiant nuoroda iš laiško: sumažinus, kitą kartą prisijungiant seniausi įrenginiai bus atjungti. Kvietimo įrenginių riba (kvietimų lentelėje) nesikeičia.', // RU: Пустое поле — действует тариф. Договорённый лимит заменяет число тарифа точно и сразу; ничего не удаляется, уменьшенный объём останавливает только новые файлы. Лимит устройств действует при входе по ссылке из письма: при уменьшении при следующем входе самые старые устройства будут отключены. Лимит устройств приглашения (в таблице приглашений) не меняется.
        'effective' => 'Dabar veikia: tarifas :plan, apimtis :quota, failas iki :file MB, įrenginių :devices.', // RU: Сейчас действует: тариф, объём, файл до N МБ, устройств
        'unlimited' => 'neribota', // RU: без лимита
        'plan' => 'Tarifas', // RU: Тариф
        'plan_until' => 'ftdsk+ galioja iki (UTC, YYYY-MM-DD)', // RU: ftdsk+ действует до (UTC)
        'quota_gb' => 'Originalų apimtis, GB', // RU: Объём оригиналов, ГБ
        'max_file_mb' => 'Vieno failo riba, MB', // RU: Лимит одного файла, МБ
        'max_devices' => 'Įrenginių skaičius', // RU: Число устройств
        'note' => 'Pastaba (kodėl sutarta kitaip; į žurnalą nerašoma)', // RU: Заметка (почему договорились иначе; в журнал не пишется)
        'referred_by' => 'Atvedė (neprivaloma; matoma mėnesio ataskaitoje, į žurnalą nerašoma)', // RU: Привёл (необязательно; видно в месячном отчёте, в журнал не пишется)
        'submit' => 'Išsaugoti sąlygas', // RU: Сохранить условия
        'saved' => 'Sąlygos išsaugotos.', // RU: Условия сохранены.
        'unchanged' => 'Nieko nepakeista.', // RU: Ничего не изменено.
        'until_required' => 'ftdsk+ reikia pabaigos datos.', // RU: Для ftdsk+ нужна дата окончания.
        'email_required' => 'ftdsk+ reikia el. pašto: pirma pridėkite jį paskyrai.', // RU: Для ftdsk+ нужен email: сначала добавьте его аккаунту.
        'until_past' => 'Pabaigos data turi būti šiandien arba vėliau.', // RU: Дата окончания должна быть сегодня или позже.
        // Laukų klaidos (be lang/lt/validation.php).
        'bad' => [
            'plan' => 'Pasirinkite tarifą.', // RU: Выберите тариф.
            'plan_until' => 'Data turi būti tikra ir formatu YYYY-MM-DD.', // RU: Дата должна быть настоящей, формат YYYY-MM-DD.
            'quota_gb' => 'Apimtis: skaičius nuo 0,01 iki 999999 GB, ne daugiau kaip 2 skaitmenys po kablelio.', // RU: Объём: число от 0,01 до 999999 ГБ, не больше 2 знаков после запятой.
            'max_file_mb' => 'Failo riba: skaičius nuo 0,01 iki 999999 MB, ne daugiau kaip 2 skaitmenys po kablelio.', // RU: Лимит файла: число от 0,01 до 999999 МБ, не больше 2 знаков после запятой.
            'max_devices' => 'Įrenginių skaičius: sveikas skaičius nuo 1 iki :max.', // RU: Число устройств: целое от 1 до :max.
            'limits_note' => 'Pastaba: ne daugiau kaip 200 ženklų.', // RU: Заметка: не больше 200 знаков.
            'referred_by' => 'Atvedė: ne daugiau kaip 100 ženklų.', // RU: Привёл: не больше 100 знаков.
        ],
        'file_too_big' => 'Failas turi tilpti į vieną ZIP dalį: mažiau nei :mb MB.', // RU: Файл должен помещаться в одну часть ZIP: не больше N МБ.
    ],
    'dispute' => [
        'title' => 'Mokėjimo ginčas', // RU: Спор по платежу
        'hint' => 'Ginčo žyma uždėta :date. Kol ji stovi, paskyra negali pirkti ar tęsti ftdsk+. Nuimti tik išsprendus ginčą.', // RU: Метка спора поставлена :date. Пока она стоит, аккаунт не может покупать или возобновлять ftdsk+. Снимать только после решения спора.
        'submit' => 'Nuimti ginčo žymą', // RU: Снять метку спора
        'cleared' => 'Ginčo žyma nuimta.', // RU: Метка спора снята.
        'unchanged' => 'Ginčo žymos nėra.', // RU: Метки спора нет.
    ],
    'accounting' => [
        'title' => 'Buhalterija', // RU: Бухгалтерия
        'hint' => 'Mėnesio CSV: sąskaitos, kreditiniai dokumentai, Stripe mokesčiai ir išmokėjimai. Mėnuo – Vilniaus laiku. Faile yra pirkėjų rekvizitai.', // RU: CSV за месяц: счета, кредитные документы, комиссии и выплаты Stripe. Месяц — по Вильнюсу. В файле реквизиты покупателей.
        'month' => 'Mėnuo (YYYY-MM)', // RU: Месяц
        'submit' => 'Atsisiųsti CSV', // RU: Скачать CSV
        'owner_only' => 'Failą gali atsisiųsti tik savininkas.', // RU: Файл может скачать только владелец.
        'bad_month' => 'Pasirinkite mėnesį iki dabartinio.', // RU: Выберите месяц не позже текущего.
        'stripe_failed' => 'Stripe neatsakė, todėl failas nesukurtas. Pabandykite vėliau.', // RU: Stripe не ответил, файл не создан. Попробуйте позже.
        // Stulpelių tvarka – AccountingCsv.
        'columns' => [
            'Eilutė', // RU: Строка (вид)
            'Data', // RU: Дата
            'Dokumentas', // RU: Документ
            'Taiso dokumentą', // RU: Исправляет документ
            'Pirkėjas', // RU: Покупатель
            'Įmonės kodas', // RU: Код фирмы
            'PVM kodas', // RU: Код PVM
            'Adresas', // RU: Адрес
            'Šalis', // RU: Страна
            'Laikotarpis nuo', // RU: Период с
            'Laikotarpis iki', // RU: Период по
            'Suma be PVM', // RU: Сумма без PVM
            'PVM', // RU: PVM
            'Suma', // RU: Сумма
            'Stripe suma', // RU: Сумма Stripe
            'Stripe mokestis', // RU: Комиссия Stripe
            'Stripe į balansą', // RU: На баланс Stripe
            'Valiuta', // RU: Валюта
            'Stripe ID', // RU: Stripe ID
            'Atvedė', // RU: Привёл
        ],
        // Stripe balanso eilutės tipas; nežinomas rodomas kaip Stripe jį vadina.
        'stripe' => [
            'charge' => 'mokėjimas', // RU: платёж
            'payment' => 'mokėjimas', // RU: платёж
            'refund' => 'grąžinimas', // RU: возврат
            'payment_refund' => 'grąžinimas', // RU: возврат
            'payout' => 'išmokėjimas į banką', // RU: выплата в банк
            'payout_failure' => 'nepavykęs išmokėjimas', // RU: неудавшаяся выплата
            'payout_cancel' => 'atšauktas išmokėjimas', // RU: отменённая выплата
            'refund_failure' => 'nepavykęs grąžinimas', // RU: неудавшийся возврат
            'adjustment' => 'ginčas arba koregavimas', // RU: спор или корректировка
            'stripe_fee' => 'atskiras mokestis', // RU: отдельная комиссия
            'stripe_fx_fee' => 'valiutos keitimo mokestis', // RU: комиссия за обмен валюты
            'tax_fee' => 'mokestis nuo Stripe paslaugų', // RU: налог на услуги Stripe
        ],
    ],
    'export' => [
        'title' => 'Visų albumų eksportas', // RU: Выгрузка всех альбомов
        'hint' => 'Tik uždarant paslaugą arba nutraukiant sutartį: :days dienų riba šiam prašymui negalioja. Failus kabinete mato tik fotografas.', // RU: Только при закрытии сервиса или расторжении: предел в :days дней тут не действует. Файлы видит только фотограф в кабинете.
        'reason_label' => 'Priežastis', // RU: Причина
        'reason' => [
            'regular' => 'fotografo prašymas', // RU: запрос фотографа
            'closure' => 'paslaugos uždarymas', // RU: закрытие сервиса
            'termination' => 'sutarties nutraukimas', // RU: расторжение договора
        ],
        'last_pending' => 'Paskutinis: :reason, prašyta :requested, dar ruošiamas.', // RU: Последний: …, запрошен …, ещё готовится.
        'last_ready' => 'Paskutinis: :reason, prašyta :requested, paruoštas :ready.', // RU: Последний: …, запрошен …, готов …
        'submit' => 'Pradėti eksportą', // RU: Начать выгрузку
        'requested' => 'Eksportas pradėtas.', // RU: Выгрузка начата.
        'pending' => 'Ankstesnis eksportas dar ruošiamas.', // RU: Предыдущая выгрузка ещё готовится.
        'needs_email' => 'Pirma reikia paskyros el. pašto ir adreso: be jų albumai neskelbiami ir jų ZIP neruošiami.', // RU: Сначала нужны email и адрес аккаунта: без них альбомы не публикуются и ZIP не собираются.
        'bad_reason' => 'Pasirinkite priežastį.', // RU: Выберите причину.
    ],
    'jobs' => [
        'title' => 'Užduotys', // RU: Задачи
        'failed' => 'Nepavykusios užduotys', // RU: Сбойные задачи
        'queues' => 'Eilės', // RU: Очереди
        'column' => [
            'id' => 'ID', // RU: ID
            'queue' => 'Eilė', // RU: Очередь
            'job' => 'Užduotis', // RU: Задача (класс)
            'error' => 'Klaida', // RU: Ошибка (первая строка)
            'failed' => 'Nepavyko', // RU: Время сбоя
            'depth' => 'Užduočių', // RU: Задач в очереди
        ],
    ],
    'photos' => [
        'title' => 'Nuotraukos', // RU: Фото
        'filter' => 'Būsena', // RU: Статус
        'all' => 'Visi', // RU: Все
        'stuck' => 'Užstrigo', // RU: Застрявшие
        'apply' => 'Rodyti', // RU: Показать
        'column' => [
            'album' => 'Albumas', // RU: Альбом
            'name' => 'Failas', // RU: Файл (original_name)
            'bytes' => 'Baitai', // RU: Байты
            'status' => 'Būsena', // RU: Статус
            'sha256' => 'SHA-256', // RU: SHA-256 (первые 12 символов)
            'archived' => 'Antra kopija', // RU: Вторая копия (archived_at)
            'deleted' => 'Ištrinta', // RU: Удалена (deleted_at)
            'created' => 'Sukurta', // RU: Создана
        ],
        // Failed ir rejected kabineete atskirų būsenos žodžių neturi (ten tai problemų sąrašas),
        // todėl administravimo žodžiai savotiški. Keliama/Apdorojama/Paruošta – iš ftdsk.status.
        'status' => [
            'failed' => 'Nepavyko', // RU: Не удалось
            'rejected' => 'Atmesta', // RU: Отклонена
        ],
    ],
    'zip_parts' => [
        'title' => 'ZIP dalys', // RU: ZIP-части
        'long' => 'Ilgai', // RU: Долго
        'column' => [
            'album' => 'Albumas', // RU: Альбом
            'number' => 'Dalies nr.', // RU: Номер части
            'variant' => 'Dydis', // RU: Размер (original / web)
            'state' => 'Būsena', // RU: Состояние
            'bytes' => 'Baitai', // RU: Байты
            'files' => 'Failai', // RU: Файлы
            'epoch' => 'Epocha', // RU: Эпоха
            'created' => 'Sukurta', // RU: Создана
            'updated' => 'Atnaujinta', // RU: Обновлена
        ],
    ],
    'table' => [
        'empty' => 'Nieko nėra', // RU: Ничего нет
        // Vienintelis tuščios langelės žymuo visoms administravimo lentelėms ir ekranams.
        'none' => '—', // RU: — (прочерк)
        'pages' => 'Puslapiai', // RU: Страницы
        'previous' => 'Ankstesnis puslapis', // RU: Предыдущая страница
        'next' => 'Kitas puslapis', // RU: Следующая страница
    ],
    'log' => [
        'title' => 'Veiksmų žurnalas', // RU: Журнал действий
        'filter' => 'Veiksmas', // RU: Действие
        'all' => 'Visi', // RU: Все
        'apply' => 'Rodyti', // RU: Показать
        'columns' => [
            'time' => 'Laikas', // RU: Время
            'actor' => 'Kas', // RU: Кто
            'action' => 'Veiksmas', // RU: Действие
            'target' => 'Kam', // RU: Над чем
            'meta' => 'Parametrai', // RU: Параметры
            'ip' => 'IP', // RU: IP
        ],
    ],
    'logout' => 'Atsijungti', // RU: Выйти
    'step_up' => [
        // Rašymo veiksmo formos laukas (D-203): kiekvienam veiksmui – naujas kodas.
        'code' => 'Naujas kodas iš programėlės', // RU: Новый код из приложения
        // Viena klaida neteisingam, tuščiam kodui ir viršytai ribai (D-203).
        'failed' => 'Veiksmas neatliktas: kodas netinka arba bandymų per daug. Įveskite naują kodą iš programėlės arba pabandykite vėliau.', // RU: Действие не выполнено: код не подходит или слишком много попыток. Введите новый код из приложения или попробуйте позже.
    ],
];
