<?php

// ftdsk+ pirkimas (B4, B10, B11, D-255, D-460). Visi tekstai – juodraštis (Q-055): Sergej skaito PR, teisininkas vėliau (T2).
// Angliškai – lang/en/billing.php, tie patys raktai.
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
        // RU: «Кто покупает»
        'legend' => 'Pirkėjas',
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
    // RU: «Оплата»
    'pay' => 'Mokėjimas',
    // RU: «условия»
    'terms_link' => '(sąlygos)',
    // RU: «политика приватности»
    'privacy_link' => '(privatumo politika)',
    // RU: «У тебя уже оформлена подписка на ftdsk+.»
    'subscribed' => 'Prenumerata ftdsk+ jau aktyvi.',
    // RU: «Оплата ещё не завершена. Подожди несколько минут или попробуй позже.»
    'incomplete' => 'Mokėjimas dar nebaigtas. Palauk kelias minutes arba pabandyk vėliau.',
    // RU: «По твоему платежу открыт или проигран спор. Новая покупка пока закрыта; напиши нам, если это ошибка.»
    'disputed' => 'Dėl tavo mokėjimo yra atidarytas arba pralaimėtas ginčas. Naujas pirkimas kol kas uždarytas; parašyk mums, jei tai klaida.',
    // RU: «Покупка сейчас недоступна. Попробуй позже.»
    'unavailable_now' => 'Pirkimas šiuo metu nepasiekiamas. Pabandyk vėliau.',
    // RU: «Платить сейчас не нужно: твой ftdsk+ действует без даты окончания.»
    'not_needed' => 'Mokėti nereikia: tavo ftdsk+ galioja be pabaigos datos.',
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
    // Laiškai apie mokėjimą (D-292, D-485). Tekstai – juodraštis (Q-055).
    'mail' => [
        'payment_failed' => [
            // RU: «Не удалось списать оплату за ftdsk+»
            'subject' => 'Nepavyko nuskaičiuoti mokesčio už ftdsk+',
            // RU: «Не удалось списать оплату за ftdsk+. Твой ftdsk+ пока действует до :date.»
            'lead' => 'Nepavyko nuskaičiuoti mokesčio už ftdsk+. Tavo ftdsk+ dar galioja iki :date.',
            // RU: «Платёж попробуем повторить. Чтобы не прерывалось, обнови карту в кабинете, раздел ftdsk+. Если ничего не изменится, после :date план станет бесплатным; фотографии и галереи остаются.»
            'how' => 'Mokėjimą bandysime pakartoti. Kad nenutrūktų, atnaujink kortelę kabinete, skiltyje ftdsk+. Jei niekas nepasikeis, po :date planas taps nemokamas; nuotraukos ir galerijos lieka.',
        ],
        'renewal' => [
            // RU: «ftdsk+ скоро продлится на год»
            'subject' => 'ftdsk+ netrukus pratęsiamas metams',
            // RU: «Твой ftdsk+ будет продлён на год :date.»
            'lead' => 'Tavo ftdsk+ bus pratęstas metams :date.',
            // RU: «При продлении с карты спишется :amount. Если продлевать не хочешь, отмени в кабинете, раздел ftdsk+, «Atšaukti ftdsk+»: до :date всё работает как обычно.»
            'how' => 'Pratęsiant nuo kortelės bus nuskaičiuota :amount. Jei pratęsti nenori, atšauk kabinete, skiltyje ftdsk+, „Atšaukti ftdsk+“: iki :date viskas veiks kaip įprastai.',
        ],
    ],
    // Prenumeratos kabinetas (billing-cabinet). Tekstai – juodraštis (Q-055).
    'sub' => [
        // RU: «Твоя подписка ftdsk+»
        'heading' => 'Tavo ftdsk+ prenumerata',
        'plan' => [
            // RU: «Месячная подписка»
            'month' => 'Mėnesinė prenumerata',
            // RU: «Годовая подписка»
            'year' => 'Metinė prenumerata',
        ],
        // RU: «ftdsk+ действует до :date.»
        'until' => 'ftdsk+ galioja iki :date',
        // RU: «Следующее списание: :amount, :date.»
        'next' => 'Kitas nuskaitymas: :amount, :date',
        // RU: «Подписка отменена. ftdsk+ работает до :date, больше списаний не будет.»
        'cancelled' => 'Prenumerata atšaukta. ftdsk+ veiks iki :date, daugiau nuskaitymų nebus.',
        // RU: «Подписка отменена, ничего не списано и не будет списано.»
        'cancelled_trial' => 'Prenumerata atšaukta: nieko nenuskaičiuota ir nebus nuskaičiuota.',
        // RU: «Первое списание ещё не было.»
        'trial' => 'Pirmo nuskaitymo dar nebuvo.',
        // RU: «Карта: :card»
        'card' => 'Kortelė: :card',
        'card_unknown' => 'Kortelė', // RU: Карта
        // RU: «С :date подписка станет :plan: :amount.»
        'pending' => 'Nuo :date prenumerata taps „:plan“: :amount.',
        // RU: «Мы отправили карту в платёжную систему; она появится здесь через минуту.»
        'card_sent' => 'Kortelė perduota mokėjimų sistemai; po minutės ji atsiras čia.',
        // RU: «Отмена»
        'end' => 'Atšaukimas',
        // RU: «Отменить ftdsk+»
        'cancel' => 'Atšaukti ftdsk+',
        // RU: «Отказаться в течение 14 дней»
        'withdraw' => 'Atsisakyti per 14 dienų',
        // RU: «Вернём :amount на карту, а ftdsk+ закончится сразу. Отказаться можно до :date включительно.»
        'withdraw_refund' => 'Grąžinsime :amount į kortelę, o ftdsk+ baigsis iš karto. Atsisakyti gali iki :date imtinai.',
        // RU: «Ничего ещё не списано и не будет списано.»
        'withdraw_free' => 'Dar nieko nenuskaičiuota ir nebus nuskaičiuota.',
        // RU: «Сейчас не удалось проверить, сколько вернём. Обнови страницу или напиши на :email: письмо тоже считается отказом.»
        'withdraw_unknown' => 'Šiuo metu nepavyko patikrinti, kiek grąžinsime. Atnaujink puslapį arba parašyk :email: laiškas taip pat yra atsisakymas.',
        // RU: «Да, отказываюсь»
        'withdraw_confirm' => 'Taip, atsisakau',
        // RU: «Продолжить ftdsk+»
        'resume' => 'Tęsti ftdsk+',
        // RU: «Сменить карту»
        'change_card' => 'Pakeisti kortelę',
        // RU: «Перейти на годовую подписку»
        'to_year' => 'Pereiti prie metinės prenumeratos',
        // RU: «Перейти на месячную подписку»
        'to_month' => 'Pereiti prie mėnesinės prenumeratos',
        // RU: «Отменить переход»
        'revert' => 'Atšaukti perėjimą',
        // RU: «Смена начнётся после текущего оплаченного периода, без доплат и возвратов.»
        'switch_hint' => 'Keitimas įsigalios pasibaigus apmokėtam laikotarpiui, be priemokų ir grąžinimų.',
        'done' => [
            // RU: «Подписка отменена.»
            'cancelled' => 'Prenumerata atšaukta.',
            // RU: «Ты отказался от ftdsk+. Если деньги были списаны, вернём их на карту в течение 14 дней.»
            'withdrawn' => 'ftdsk+ atsisakyta. Jei pinigai buvo nuskaičiuoti, grąžinsime juos į kortelę per 14 dienų.',
            // RU: «Подписка продолжается.»
            'resumed' => 'Prenumerata tęsiasi.',
            // RU: «Смена запланирована.»
            'interval' => 'Keitimas suplanuotas.',
            // RU: «Смена отменена.»
            'reverted' => 'Keitimas atšauktas.',
        ],
        'error' => [
            // RU: «Сейчас это действие недоступно для твоей подписки.»
            'unavailable' => 'Šiuo metu šis veiksmas tavo prenumeratai negalimas.',
            // RU: «Твой отказ мы получили, но ещё не завершили: пока страница была открыта, сумма возврата изменилась. Проверь её и подтверди снова.»
            'amount_changed' => 'Tavo atsisakymą gavome, bet dar neužbaigėme: kol puslapis buvo atidarytas, grąžinama suma pasikeitė. Patikrink ją ir patvirtink iš naujo.',
        ],
    ],
];
