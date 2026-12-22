<?php

// Atsisakymo per 14 dienų patvirtinimas (D-503, Direktyvos 2011/83 11a str.). JUODRAŠTIS: tekstus parašė modelis, juos peržiūri
// Sergej (Q-055) ir teisininkas. Laiškas patvirtina tik gavimą: kiek ir kada grąžinama, pasako sąlygos.
return [
    'sent_to' => 'Patvirtinimą su data ir laiku atsiųsime į :email.', // RU: Подтверждение с датой и временем пришлём на :email.
    'already_received' => 'Tavo atsisakymą jau gavome (:at), bet jis dar neužbaigtas. Jei nepavyksta patvirtinti dar kartą, parašyk :email.', // RU: Твой отказ мы уже получили (дата, время), но он ещё не завершён. Если не получается подтвердить ещё раз, напиши на :email.
    'received_not_finished' => 'Tavo atsisakymą gavome, patvirtinimą siunčiame el. paštu. Mokėjimų sistema dabar neatsako, todėl atsisakymas dar neužbaigtas. Pabandyk dar kartą šiandien arba parašyk :email.', // RU: Твой отказ мы получили, подтверждение отправляем на email. Платёжная система сейчас не отвечает, поэтому отказ ещё не завершён. Попробуй ещё раз сегодня или напиши на :email.
    'mail' => [
        'subject' => 'Gavome tavo pareiškimą atsisakyti ftdsk+ sutarties', // RU: Мы получили твоё заявление об отказе от договора ftdsk+
        // RU: Мы получили твоё заявление об отказе от договора.
        'lead' => 'Gavome tavo pareiškimą atsisakyti sutarties:',
        // RU: Заявление: пользуюсь правом отказаться в течение 14 дней и отказываюсь от договора подписки ftdsk+ (условия сервиса, раздел 12).
        'statement' => 'Pareiškimas: naudojuosi teise atsisakyti per 14 dienų ir atsisakau ftdsk+ prenumeratos sutarties (paslaugos sąlygų 12 skyrius).',
        'account' => 'Paskyra: :account', // RU: Аккаунт: …
        'subscription' => 'Prenumeratos numeris: :id', // RU: Номер подписки: …
        'submitted' => 'Pateikta: :at', // RU: Подано: дата, время, часовой пояс
        // RU: Это письмо подтверждает, что мы получили заявление; сохрани его. Если деньги уже были списаны, порядок возврата — в разделе 12 условий сервиса. Вопросы: …
        'note' => 'Šis laiškas patvirtina, kad pareiškimą gavome: išsaugok jį. Jei pinigai jau buvo nuskaičiuoti, jų grąžinimo tvarka – paslaugos sąlygų 12 skyriuje. Klausimai: :email',
    ],
];
