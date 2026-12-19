<?php

// ftdsk+ pirkimas (B4, B10, B11, D-255, D-460). Visi tekstai – juodraštis (Q-055): Sergej skaito PR, teisininkas vėliau (T2).
// Formą ir laiškus jungia stripe-checkout PR; angliškus parašo G (cabinet-en).
return [
    // RU: «Выбрать ftdsk+»
    'title' => 'Rinktis ftdsk+',
    'interval' => [
        // RU: «:price в месяц»
        'month' => ':price per mėnesį',
        // RU: «:price в год»
        'year' => ':price per metus',
    ],
    'buyer' => [
        // RU: «Покупаю как частное лицо»
        'person' => 'Perku kaip privatus asmuo',
        // RU: «Покупаю как фирма или индивидуальная деятельность (IV)»
        'company' => 'Perku kaip įmonė ar individuali veikla',
        // RU: «При покупке как фирма право отказа в течение 14 дней не действует.»
        'company_no_withdrawal' => 'Perkant kaip įmonei ar individualiai veiklai, 14 dienų atsisakymo teisė netaikoma.',
    ],
    'field' => [
        // RU: «Имя и фамилия или название фирмы»
        'name' => 'Vardas ir pavardė arba įmonės pavadinimas',
        // RU: «Код фирмы или индивидуальной деятельности»
        'company_code' => 'Įmonės ar individualios veiklos kodas',
        // RU: «Код плательщика НДС (PVM), если есть»
        'vat_code' => 'PVM mokėtojo kodas (jei yra)',
        // RU: «Адрес»
        'address' => 'Adresas',
        // RU: «Страна»
        'country' => 'Šalis',
    ],
    // RU: «Пока ftdsk+ продаём только покупателям с адресом в Литве. Бесплатный план работает для всех.»
    'only_lithuania' => 'Kol kas ftdsk+ parduodame tik pirkėjams, kurių adresas Lietuvoje. Nemokamas planas veikia visiems.',
    'consent' => [
        // RU: «Соглашаюсь с условиями сервиса и политикой приватности.»
        'terms' => 'Sutinku su paslaugos sąlygomis ir privatumo politika.',
        // RU: «Прошу начать оказывать услугу сразу. Понимаю, что при отказе в течение 14 дней заплачу только за уже использованные дни.»
        'immediate_start' => 'Prašau pradėti teikti paslaugą iš karto. Suprantu, kad atsisakęs per 14 dienų sumokėsiu tik už jau panaudotas dienas.',
    ],
    'window' => [
        // RU: «Кнопка «Выбрать ftdsk+» появится :date, за :days дн. до конца текущего ftdsk+.»
        'opens_at' => 'Mygtukas „Rinktis ftdsk+“ atsiras :date, likus :days d. iki dabartinio ftdsk+ pabaigos.',
        // RU: «Карту вводишь сейчас, :amount спишем :date, когда закончится текущий ftdsk+. До этого можно отменить, ничего не платя.»
        'trial' => 'Kortelę įvesi dabar, o :amount nuskaičiuosime :date, kai baigsis dabartinis ftdsk+. Iki tol gali atšaukti nieko nemokėdamas.',
        // RU: «Карту вводишь сейчас, ничего не спишем. :amount спишем :date, когда закончится текущий ftdsk+.»
        'anchored' => 'Kortelę įvesi dabar, nieko nenuskaičiuosime. :amount nuskaičiuosime :date, kai baigsis dabartinis ftdsk+.',
        // RU: «:amount спишем сразу.»
        'charge_now' => ':amount nuskaičiuosime iš karto.',
    ],
    // RU: «Перейти к оплате»
    'submit' => 'Pereiti prie mokėjimo',
    // RU: «Тариф»
    'plan' => 'Planas',
    // RU: «условия»
    'terms_link' => '(sąlygos)',
    // RU: «У тебя уже оформлена подписка на ftdsk+. Управление картой и отменой появится в кабинете позже.»
    'subscribed' => 'Prenumerata ftdsk+ jau aktyvi. Kortelės ir atšaukimo valdymas kabinete atsiras vėliau.',
    // RU: «Платить сейчас не нужно: твой ftdsk+ действует без даты окончания.»
    'not_needed' => 'Mokėti nereikia: tavo ftdsk+ galioja be pabaigos datos.',
    'buyer' => [
        // RU: «Кто покупает»
        'legend' => 'Pirkėjas',
    ],
    'return' => [
        // RU: «Ждём подтверждения оплаты от платёжной системы. Когда оно придёт, ftdsk+ включится сам; страницу можно закрыть.»
        'waiting' => 'Laukiame mokėjimo patvirtinimo iš mokėjimų sistemos. Kai jis ateis, ftdsk+ įsijungs pats; puslapį gali uždaryti.',
        // RU: «К галереям»
        'back' => 'Į galerijas',
    ],
    'error' => [
        // RU: «Заполни это поле.»
        'required' => 'Užpildyk šį laukelį.',
        // RU: «Проверь это поле: значение не подходит.»
        'invalid' => 'Patikrink šį laukelį: reikšmė netinka.',
        // RU: «Нужно согласие с условиями и политикой приватности.»
        'terms' => 'Reikia sutikti su sąlygomis ir privatumo politika.',
        // RU: «Отметка нужна, чтобы начать оказывать услугу сразу.»
        'immediate_start' => 'Šios žymos reikia, kad paslaugą pradėtume teikti iš karto.',
        // RU: «Сейчас купить ftdsk+ нельзя. Проверь, что написано ниже.»
        'unavailable' => 'Dabar ftdsk+ nusipirkti negalima. Pažiūrėk, kas parašyta žemiau.',
        // RU: «Не удалось открыть страницу оплаты. Ничего не списано, попробуй ещё раз чуть позже.»
        'gateway' => 'Nepavyko atidaryti mokėjimo puslapio. Nieko nenuskaičiuota, pabandyk dar kartą šiek tiek vėliau.',
    ],
];
