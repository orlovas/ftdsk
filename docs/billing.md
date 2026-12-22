# ftdsk: оплата ftdsk+ и счета

Решения: D-249, D-255, D-256, D-267, D-269, D-270, D-276, D-277, D-292…D-294 (части про «счёт до оплаты» не действуют,
см. ниже), D-327, D-458…D-465, B10–B13 (`claude/ftdsk-qa-billing-2026-12-18.md`). Вопросы VMI: Q-086…Q-089.

## Как это устроено

- Stripe Checkout в режиме подписки, только карта, только EUR: 19,90 €/мес. или 199 €/год (`config/ftdsk.php`,
  `billing`). Письма, квитанции и страницы счетов Stripe клиенту выключены в Stripe; налоговый документ один — наш PDF.
- Продаём только покупателям с адресом в Литве (B11). Страна проверяется в форме кабинета до перехода в Stripe (B4).
- `accounts.plan_until` ставится **только** по вебхуку об оплаченном счёте Stripe, никогда по возврату на сайт.
  Каждое событие Stripe обрабатывается один раз (`stripe_events`).
- Наш счёт выпускается после каждой успешной оплаты (D-459). Бесплатные периоды (приглашение, зачёт D-277) документов
  на 0 € не создают, пока VMI не ответит иначе (Q-088).
- Выданный документ не меняется (D-276). Исправление и возврат — новым документом (кредитный счёт) со своей нумерацией.

## Таблицы (приняты, D-478)

Деньги везде в центах (`unsigned int`), валюта только `EUR`. Время в UTC, как во всей программе.

### `accounts` — новые столбцы

| столбец | тип | смысл |
|---|---|---|
| `stripe_customer_id` | string(255), null, unique | клиент Stripe; создаётся при первом Checkout |
| `stripe_subscription_id` | string(255), null, unique | текущая подписка Stripe; null — подписки нет или закрыта |
| `subscription_interval` | string(5), null | `month` или `year`: какой план оплачивается сейчас (для кабинета и смены месяц ↔ год) |
| `subscription_status` | string(20), null | зеркало статуса подписки Stripe (`trialing`, `active`, `past_due`, `canceled`…), обновляется вебхуками |
| `subscription_cancel_at` | timestamp, null | клиент нажал «Atšaukti ftdsk+»: подписка закончится в эту дату (конец оплаченного периода, D-267) |
| `price_locked_until` | date, null | гарантия цены приглашённым (D-269): до этой даты действует отдельный Price 19,90 € / 199 €; у остальных null |
| `payment_disputed_at` | timestamp, null | спор по карте открыт: отметка в админке, ftdsk+ автоматически не отключается |
| `referred_by` | string(100), null | «привёл» (B13): необязательное поле, заполняет оператор; по нему месячный отчёт |

Индексов, кроме двух `unique`, нет: поиск по аккаунту идёт по `id`, вебхук находит аккаунт по
`stripe_customer_id`.

### `billing_profiles` — покупатель (B4)

Одна строка на аккаунт. Это данные для **следующих** счетов; выданный счёт хранит свою копию (см. `invoices`), поэтому
правка профиля выданных документов не меняет.

| столбец | тип | смысл |
|---|---|---|
| `account_id` | ulid, PK, FK → `accounts`, cascade | чей профиль |
| `buyer_type` | string(8) | `person` — частное лицо; `company` — фирма или IV (тогда 14 дней отказа нет, D-255, D-460) |
| `name` | string(200) | имя и фамилия либо название фирмы / IV |
| `company_code` | string(20), null | код компании (обязателен для `company`) |
| `vat_code` | string(20), null | PVM-код, если есть |
| `address` | string(300), null | адрес (обязателен для `company`; для `person` — вопрос ниже) |
| `country` | char(2) | `LT`; список разрешённых стран — `config('ftdsk.billing.countries')` (ключ появится в `stripe-checkout` 2/3), ЕС добавляется конфигом после Q-086 |
| `terms_accepted_at` | timestamp, null | когда последний раз принял условия и политику приватности в форме покупки |
| `terms_version` | string(20), null | какую редакцию условий принял (дата редакции `/salygos`) |
| `immediate_start_at` | timestamp, null | потребитель отметил «прошу начать сразу, понимаю правила отказа» (только `person`) |
| `created_at`, `updated_at` | timestamps | |

### `invoices` — счета и кредитные счета

Одна таблица на оба вида документов: у них одни и те же реквизиты, а кредитный счёт ссылается на свой счёт.

| столбец | тип | смысл |
|---|---|---|
| `id` | ulid, PK | |
| `kind` | string(12) | `invoice` или `credit_note` |
| `series` | string(10) | серия из конфига (`billing.invoice.series` / `billing.credit_note.series`) |
| `number` | unsigned int | номер внутри серии, без пропусков (берётся из `document_sequences` под блокировкой) |
| `full_number` | string(30), unique | как напечатан на PDF (формат в конфиге; окончательный ждёт Q-087) |
| `account_id` | ulid, null, FK → `accounts`, **null on delete** | чей документ; при удалении аккаунта документ остаётся (вопрос ниже) |
| `credits_invoice_id` | ulid, null, FK → `invoices`, restrict | для `credit_note`: какой счёт исправляет |
| `issued_at` | timestamp | дата выдачи |
| `service_from`, `service_to` | date | оплаченный период ftdsk+ |
| `interval` | string(5) | `month` или `year` |
| `buyer_type`, `buyer_name`, `buyer_company_code`, `buyer_vat_code`, `buyer_address`, `buyer_country`, `buyer_email` | копия профиля на момент выдачи | реквизиты не меняются вместе с профилем |
| `currency` | char(3) | `EUR` |
| `amount_net` | unsigned int | сумма без налога, центы |
| `vat_rate_bp` | unsigned smallint | ставка PVM в базисных пунктах; сейчас 0 (D-256). Станет MB Jodian плательщиком (Q-086) — миграция не нужна |
| `vat_amount` | unsigned int | налог, центы; сейчас 0 |
| `amount_gross` | unsigned int | сумма с налогом, центы (для кредитного счёта — возвращённая сумма, положительное число) |
| `stripe_invoice_id` | string(255), null, unique | счёт Stripe, по оплате которого выпущен наш (один наш счёт на одну оплату) |
| `stripe_charge_id` | string(255), null | платёж Stripe (ссылка на оплату; по нему возврат и комиссия) |
| `stripe_refund_id` | string(255), null, unique | для `credit_note`: возврат Stripe |
| `pdf_path` | string(255), null | путь в закрытом хранилище (не в `public/`) |
| `pdf_sha256` | char(64), null | хэш PDF |
| `created_at` | timestamp | без `updated_at`: строка не меняется |

Индексы: `unique(kind, series, number)`, `unique(full_number)`, `index(account_id, issued_at)` (кабинет и CSV),
`index(issued_at)` (месячный CSV).

Неизменность: после вставки меняется только одно — `pdf_path` и `pdf_sha256` из null в значение, один раз, когда PDF
готов. Это проверит тест; остальные столбцы программа не пишет.

### `document_sequences` — нумерация без пропусков

| столбец | тип | смысл |
|---|---|---|
| `series` | string(10), PK | серия |
| `next_number` | unsigned int | следующий номер |

Номер берётся в той же транзакции, что и вставка документа (`lockForUpdate`), поэтому два вебхука одновременно не
получат один номер, а откат транзакции не оставит дыры.

### `stripe_events` — каждое событие один раз

| столбец | тип | смысл |
|---|---|---|
| `id` | string(255), PK | id события Stripe (`evt_…`) |
| `type` | string(100) | тип события |
| `received_at` | timestamp | когда пришло |
| `processed_at` | timestamp, null | когда обработано; null — упало, Stripe пришлёт снова |

Тело события не хранится (там email и адрес покупателя). Неизвестные типы записываются с `processed_at` и больше
ничего не делают.

## Что не хранится никогда

- Номер карты, срок, CVC: их видит только Stripe. Карту «Visa •••• 4242» кабинет спрашивает у Stripe при показе.
- Тело событий Stripe и ответы API Stripe целиком.
- Месячный CSV для бухгалтерии (D-477, D-490): `/admin/accounting`, только owner со свежим кодом; `AccountingCsv` пишет строки
  наших документов (`invoices`, минус у кредитного) и строки баланса Stripe — платежи с комиссией, возвраты, выплаты на банк, — которые
  берутся из API Stripe в момент выгрузки и у нас не хранятся. Со счётом платёж и спор связываются через Stripe-счёт (`invoice_payments`,
  один запрос на платёж), возврат — по своему id. Незаконченный месяц — файл с пометкой `-nepilnas`. Суммы документов и Stripe — в разных столбцах. Месяц — по Вильнюсу.
  Stripe не ответил — файла нет. «Привёл» (`accounts.referred_by`) заполняется в условиях аккаунта, в CSV — значение на момент выгрузки.
- Ключи Stripe: только из окружения (`STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, id цен).

## Решения Sergej по схеме (18.12)

- **D-478** — схема выше принята как есть. Любое изменение столбца — снова вопрос Sergej.
- **D-479** — частное лицо: в форме только имя и страна; `billing_profiles.address` и `invoices.buyer_address` остаются
  nullable. Если VMI (Q-087) скажет, что адрес на счёте физлицу обязателен, адрес включается в форме, без миграции.
- **D-480** — при удалении аккаунта счета остаются (`invoices.account_id` → null, реквизиты покупателя в самом счёте),
  срок хранения 10 лет. Срок проверяется по закону о бухучёте и у VMI (Q-137), текст для политики приватности — юристу.
  Очистка по сроку не реализована и не будет, пока нет ответа Q-137.
- **D-481** — `price_locked_until = 2030-03-31` ставит миграция `lock_price_for_invited_accounts` всем аккаунтам, у
  которых есть активированное приглашение с ftdsk+ (`invites.plan = plus` и хотя бы одна запись в `device_sessions` с
  этим `invite_id`; бета-тестеры включены), и `InviteActivator` — при активации нового приглашения с ftdsk+, если даты
  ещё нет. Дата в `config('ftdsk.billing.price_locked_until')`; уже стоящая дата не меняется.
- **D-483** — окно покупки: если до `plan_until` меньше 48 ч + 60 мин (минимум Stripe для `trial_end` + жизнь сессии),
  Checkout создаётся с `billing_cycle_anchor = plan_until` и `proration_behavior=none`: сейчас ничего не списывается,
  первый платёж и счёт — в момент `plan_until`. Нулевой `invoice.paid` (если придёт) `plan_until` не двигает и документа не создаёт.
- **D-487** — красная зона до 21 файла; в неё добавлен `app/Support/StripeSignature.php` (проверка подписи вебхука).
- **D-488** — `lang/en/billing.php` пустой, `billing.*` в `tests/Feature/Lang/untranslated.php`; английские тексты пишет G.
- **D-494 (подтверждено 21.12.2026)** — в `Checkout.Session#create` (`subscription` и `setup`) вместо удалённого с API `2026-09-30.endive` параметра `payment_method_types` передаётся `allowed_payment_method_types: ['card']` (`stripe/stripe-php` v24.0.0 закрепляет `2026-12-16.endive`). Проверка в живом test-режиме — **Q-138**.
- **D-495 (21.12.2026)** — спор по карте (chargeback):
  - `charge.dispute.created`: сначала берём текущий статус у Stripe (`disputes->retrieve`). Если уже закрыт без потерь (`won`, `warning_closed`, `prevented`) — флаг не ставим и подписку не трогаем. Если `lost` — путь проигранного спора. Иначе ставим `payment_disputed_at`, снимаем `SubscriptionSchedule` и переводим подписку в `cancel_at_period_end` (`active`/`trialing`/`past_due`; `unpaid` отменяем сразу без ожидания; `incomplete`/мёртвую не трогаем), ftdsk+ до `plan_until`, новая покупка и возобновление закрыты.
  - `charge.dispute.closed` с `lost`: отменяем подписку в Stripe сразу без возврата (пропускаем, если уже `canceled`/`incomplete_expired`), `plan_until = сейчас` (`PlanEnder`, D-485), `payment_disputed_at` остаётся; снимает её оператор в админке (`admin.accounts.dispute.clear`, owner + TOTP, `ActionLog`).
  - `charge.dispute.closed` с `won` / `warning_closed` / `prevented`: снимаем `payment_disputed_at` (без миграции/таблицы нескольких споров), подписка остаётся отменённой с конца периода — клиент может нажать «Tęsti».
- **D-496 (21.12.2026)** — профилактика второго Checkout без миграции: перед первым Checkout создаём клиента Stripe (`customers->create` с ключом идемпотентности `ftdsk-customer-<account_id>`) и сохраняем в `accounts.stripe_customer_id`; перед созданием новой Checkout Session (покупка или смена карты) закрываем (`checkout.sessions.expire`) все открытые сессии этого клиента. `accounts.checkout_session_id` не нужна; D-491 остаётся второй линией защиты.
- **D-497 (21.12.2026)** — если на лишнюю подписку уже выпущен наш счёт, при возврате автоматически выпускается кредитный документ на полную сумму: возврат лишней подписки, как и любой другой, приходит событием `charge.refunded` (см. ниже).
- **D-498 (21.12.2026)** — `terms_version` хранит дату публикации `/salygos` (`ГГГГ-ММ-ДД`) в `.env`. При живом ключе (`sk_live_…`) или `STRIPE_ALLOW_LIVE_EVENTS=true` покупка не открывается, пока `terms_version` начинается с `draft`; причина пишется в журнал без секретов.
- **D-499 (21.12.2026)** — триггер БД против UPDATE/DELETE в `invoices` не добавляем; неизменяемость держат модель `Invoice` и `InvoiceImmutableTest`.
- **Q-137 (21.12.2026)** — 10 лет (D-480) не меняются; для неплательщика PVM нормативный акт уточняется у VMI вместе с Q-087.
- **Q-138 (PROPOSED)** — проверить в test-режиме Stripe на API `2026-12-16.endive`, что Checkout Session в режимах `subscription` и `setup` открывается только с картой при `allowed_payment_method_types: ['card']` (и с `currency: 'eur'` в `setup`).
- **Подтверждено 21.12.2026 (billing-review-fixes-1)** — запоздавший `invoice.paid` при пустом `stripe_subscription_id` и статусе `canceled`/`incomplete_expired` не привязывает подписку обратно, но `plan_until` и счёт остаются (деньги получены).

## Как это устроено в коде

- Возврат денег → кредитный документ (`RefundHandler`, `InvoiceIssuer::credit()`), кто бы возврат ни начал: отказ в 14 дней, лишняя подписка
  (D-491) или оператор в Stripe Dashboard. По `charge.refunded` список возвратов и счёт Stripe спрашиваются у Stripe:
  в самом событии их нет. Один возврат — один документ (`stripe_refund_id`); серия `FTDK`; покупатель и период — копия
  исходного счёта; сумма хранится положительной (D-478), минус — только при показе (PDF, кабинет); все кредитные вместе не больше счёта.
  Нет нашего счёта — только сообщение оператору. `plan_until` этот обработчик меняет только для прерванного отказа (ниже).
- Возврат, который не помещается в счёт (валюта, сумма), пропускается с сообщением оператору: остальные получают документы.
- Возврат, который позже не прошёл (`refund.failed` → `RefundFailedHandler`), документ не отменяет: оператору — сообщение, что
  денег у клиента нет. В Stripe Dashboard у вебхука должны быть включены `charge.refunded` и `refund.failed`.
- Отказ потребителя в 14 дней (`Withdrawal`, D-463, ToS 12): только частное лицо (по копии в счёте) и только первый платёж
  подписки, до конца 14-го дня по Вильнюсу. Возврат = оплачено × неиспользованные дни / дни периода, центы вверх, минус то, что
  по этому счёту уже вернули; использованный день — полные сутки с момента списания. Сначала возврат, потом отмена подписки и
  `plan_until = сейчас`: возврат помечен `metadata.withdrawn_subscription`, поэтому прерванный отказ закончит
  `charge.refunded`, а повторный клик второй раз денег не вернёт. До первого платежа (в Stripe нет оплаченного счёта подписки,
  какой бы ни был статус) — отмена сразу, без денег и документов; бесплатный период остаётся, отсрочка неоплаты — нет.
- Запоздавшее `customer.subscription.updated` не привязывает конченую подписку: если у аккаунта подписки нет, а последняя
  отменена, живость новой спрашивается у Stripe.
- PDF (`InvoicePdf`, D-459, D-500, D-505): каждые 5 минут `ftdsk:invoice-pdfs` берёт документы с `pdf_path = null`, строит PDF
  (dompdf, DejaVu Sans, всегда по-литовски), кладёт в OVH `i/<id>.pdf` через `OriginalStore::writeInvoice()` и один раз пишет
  `pdf_path` и `pdf_sha256`. Минус у кредитного документа — только при показе (`Invoice::signedCents()`), в базе сумма положительная. Реквизиты — `LANDING_COMPANY_NAME`, `_CODE`, `_ADDRESS`,
  `LANDING_CONTACT_EMAIL`; без любого из них PDF не создаётся; через час без PDF оператору сообщение, раз в сутки на документ. Пока `BILLING_INVOICE_DRAFT` не
  `false`, на PDF стоит «JUODRAŠTIS»; при `STRIPE_ALLOW_LIVE_EVENTS=true` черновик не создаётся совсем (исправить его было бы нельзя).
- Доставка (ToS 5.7): в той же транзакции, где записан `pdf_path`, ставится `SendInvoice` — одно письмо с PDF во вложении; перед отправкой
  сверяется `pdf_sha256`. 6 попыток за ~5 часов (если хранилище не отказывает, а висит — ~30 минут: повтор идёт по `retry_after` очереди), потом (и если адреса нет) — сообщение оператору; повтор после сбоя почты может дать
  второе письмо с тем же документом. В кабинете `/app/billing/invoices` — список документов и ссылка (`InvoiceController`): только свои,
  через подписанный адрес OVH на 15 минут; `FTDSK_BILLING_ENABLED=false` их не закрывает. Ссылка на список — в письме, на `/app/billing`
  и в профиле.
- Модели `BillingProfile`, `Invoice`, `StripeEvent`; таблица `document_sequences` — только через
  `App\Services\DocumentNumbers` (`next()` берёт номер под `lockForUpdate`, `format()` печатает `FTD-000001`).
- `Invoice` не обновляется и не удаляется: единственное допустимое изменение — `attachPdf()` (из null, один раз).
  Защита на уровне модели (`performUpdate`/`performDeleteOnModel`, UPDATE с условием `pdf_path IS NULL`, поэтому два
  процесса не перезапишут PDF друг друга); `saveQuietly` её не обходит; от массового `update()`/`delete()` и
  `DB::table('invoices')` защищает `tests/Architecture/InvoiceImmutableTest`. Триггера в БД нет (он вышел бы за схему D-478).
- Серии `FTD` (счета) и `FTDK` (кредитные) и длина номера — `config('ftdsk.billing')`, черновик до Q-087.
