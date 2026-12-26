<?php

// Sąskaitos faktūros ir kreditinio dokumento PDF (D-459, D-500, D-505). JUODRAŠTIS (Q-055), kol VMI neatsakė (Q-087): tekstus
// parašė modelis, juos peržiūri Sergej.
return [
    'title' => [
        'invoice' => 'Sąskaita faktūra', // RU: Счёт-фактура
        'credit_note' => 'Kreditinis dokumentas', // RU: Кредитный документ
    ],
    'draft' => 'JUODRAŠTIS', // RU: ЧЕРНОВИК
    'number' => 'Serija ir numeris: :number', // RU: Серия и номер
    'issued' => 'Išrašymo data: :date', // RU: Дата выставления
    'credits' => 'Taisoma sąskaita: :number, išrašyta :date', // RU: Исправляемый счёт: …, выставлен …
    'seller' => 'Pardavėjas', // RU: Продавец
    'buyer' => 'Pirkėjas', // RU: Покупатель
    'company_code' => 'Įmonės kodas :code', // RU: Код предприятия
    'buyer_code' => 'Įmonės ar individualios veiklos kodas :code', // RU: Код фирмы или индивидуальной деятельности
    'vat_code' => 'PVM mokėtojo kodas :code', // RU: Код плательщика НДС
    'service' => 'Paslauga', // RU: Услуга
    'quantity' => 'Kiekis', // RU: Количество
    'price' => 'Kaina', // RU: Цена
    'amount' => 'Suma', // RU: Сумма
    'item' => [
        'month' => 'ftdsk+ prenumerata, 1 mėnuo', // RU: Подписка ftdsk+, 1 месяц
        'year' => 'ftdsk+ prenumerata, 1 metai', // RU: Подписка ftdsk+, 1 год
    ],
    'period' => 'Laikotarpis: :from – :to', // RU: Период
    'total' => 'Iš viso', // RU: Итого
    'no_vat' => 'PVM neskaičiuojamas: :company nėra PVM mokėtoja.', // RU: НДС не начисляется: … не плательщик НДС.
    'payment' => [
        'invoice' => 'Apmokėta mokėjimo kortele.', // RU: Оплачено картой.
        'credit_note' => 'Suma grąžinama į mokėjimo kortelę.', // RU: Сумма возвращается на карту.
    ],
    'list' => [
        'title' => 'Sąskaitos', // RU: Счета
        'all' => 'Visos sąskaitos', // RU: Все счета
        'back' => '← Į tarifą', // RU: ← К тарифу
        'about' => ':title, :date, :amount', // RU: вид документа, дата, сумма
        'empty' => 'Sąskaitų dar nėra.', // RU: Счетов пока нет.
        'preparing' => 'Ruošiama', // RU: Готовится
        'download' => 'Atsisiųsti PDF', // RU: Скачать PDF
    ],
    'mail' => [
        'cabinet' => 'Visi dokumentai kabinete: :url', // RU: Все документы в кабинете: адрес.
        'invoice' => [
            'subject' => 'ftdsk+ sąskaita :number', // RU: Счёт ftdsk+ …
            'text' => 'Mokėjimą gavome. Sąskaita :number – priede.', // RU: Оплату получили. Счёт … — во вложении.
        ],
        'credit_note' => [
            'subject' => 'ftdsk+ kreditinis dokumentas :number', // RU: Кредитный документ ftdsk+ …
            'text' => 'Pinigus grąžiname į mokėjimo kortelę. Kreditinis dokumentas :number – priede.', // RU: Деньги возвращаем на карту. Кредитный документ … — во вложении.
        ],
    ],
];
