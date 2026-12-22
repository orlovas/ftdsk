<?php

// Atsisakymo per 14 dienų patvirtinimas (D-503, Direktyvos 2011/83 11a str.). JUODRAŠTIS: tekstus parašė modelis, juos peržiūri
// Sergej (Q-055) ir teisininkas. Laiškas patvirtina tik gavimą: kiek ir kada grąžinama, pasako sąlygos.
return [
    'sent_to' => 'Patvirtinimą su data ir laiku atsiųsime į :email.', // RU: Подтверждение с датой и временем пришлём на :email.
    'received_not_finished' => 'Tavo atsisakymą gavome, patvirtinimas išsiųstas el. paštu. Mokėjimų sistema dabar neatsako, todėl jis dar neužbaigtas: pabandyk vėliau arba parašyk :email.', // RU: Твой отказ мы получили, подтверждение отправлено на email. Платёжная система сейчас не отвечает, поэтому он ещё не завершён: попробуй позже или напиши на :email.
    'mail' => [
        'subject' => 'Gavome tavo atsisakymą nuo ftdsk+ sutarties', // RU: Мы получили твой отказ от договора ftdsk+
        // RU: Мы получили твоё заявление об отказе от договора.
        'lead' => 'Gavome tavo pareiškimą atsisakyti sutarties.',
        // RU: Заявление: отказываюсь от договора подписки ftdsk+ в течение 14 дней (условия сервиса, раздел 12).
        'statement' => 'Pareiškimas: atsisakau ftdsk+ prenumeratos sutarties per 14 dienų (paslaugos sąlygų 12 skyrius).',
        'account' => 'Paskyra: :account', // RU: Аккаунт: …
        'subscription' => 'Prenumeratos numeris: :id', // RU: Номер подписки: …
        'submitted' => 'Pateikta: :at', // RU: Подано: дата, время, часовой пояс
        // RU: Это письмо подтверждает, что мы получили заявление; сохрани его. Если деньги уже были списаны, порядок возврата — в разделе 12 условий сервиса. Вопросы: …
        'note' => 'Šis laiškas patvirtina, kad pareiškimą gavome: išsaugok jį. Jei pinigai jau buvo nuskaičiuoti, jų grąžinimo tvarka – paslaugos sąlygų 12 skyriuje. Klausimai: :email',
    ],
];
