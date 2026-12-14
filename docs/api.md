# ftdsk API для плагина Lightroom

По этому файлу пишется плагин (полоса G). Заменяет раздел 3 контракта `ftdsk-parallel-ai-contract-2026-12-01`.
API служит только плагину (D-437). `/api/v1` может меняться; в кабинете и на лендинге пишем «Lightroom», не «API».

Адрес: `https://<домен ftdsk>/api/v1`. Тела запросов и ответов – JSON (`Content-Type: application/json`).

## Токены

Токен фотограф создаёт в кабинете, на странице «Lightroom» (`/app/lightroom`). Он показывается один раз, в базе лежит
только SHA-256. Срока у токена нет, его можно отозвать; подтверждение нового email отзывает все токены.
Токен не считается устройством. На аккаунт – не больше `ftdsk.api.max_tokens` (5) активных.

Плагин передаёт его в каждом запросе: `Authorization: Bearer <токен>`. Хранит в `LrPasswords`, в логи не пишет.
`Accept-Language: en` или `lt` задаёт язык поля `message` (без заголовка – литовский).

## Ошибки и повторы

```json
{"error": "plan_required", "message": "Uploading through the plugin needs ftdsk+."}
```

Повторять только `429` (подождать `Retry-After` секунд) и `5xx`. Ответ `5xx` может быть без поля `error`.
Лимит – 300 запросов в минуту на токен.

| HTTP | `error` | Когда |
|---|---|---|
| 401 | `unauthorized` | токена нет, он неверный или отозван |
| 403 | `plan_required` | загрузка без активного ftdsk+; токен остаётся рабочим |
| 404 | `not_found` | нет такого адреса, альбома, фото, раздела; чужое и корзина тоже «нет» |
| 405 | `method_not_allowed` | не тот метод |
| 409 | `section_exists` | раздел с таким именем уже есть |
| 409 | `checksum_mismatch` | в хранилище другое содержимое; начать загрузку заново |
| 422 | `invalid_request` | неверные поля; их имена в `fields` |
| 422 | `unsupported_format`, `empty_file`, `file_too_large` | файл не принимается |
| 422 | `quota_exceeded` | в аккаунте нет места |
| 422 | `extension_mismatch` | замена файлом другого формата |
| 422 | `upload_failed` | объекта в хранилище нет или размер другой; начать загрузку заново |
| 429 | `rate_limited` | слишком часто |
| 503 | `storage_unavailable` | хранилище не отвечает |

## `GET /me`

Вызывать при запуске плагина.

```json
{"account": {"email": "jonas@example.com", "name": "Jonas"}, "plus_active": true, "file_limit_bytes": 26214400,
 "plugin": {"latest_version": "0.1.0", "minimum_version": "0.1.0", "download_url": null}}
```

Версия ниже `minimum_version` – не публиковать, показать ссылку; ниже `latest_version` – только предложить обновиться.
`download_url` равен `null`, пока плагина нет. Файлы больше `file_limit_bytes` плагин пропускает (D-432).

## Альбомы

Набор коллекций Lightroom = галерея, коллекция внутри него = раздел, одиночная коллекция = галерея без разделов.
Удаление коллекции или набора в Lightroom на ftdsk ничего не удаляет: удаления альбомов и разделов в API нет.

| Запрос | Тело | Ответ |
|---|---|---|
| `GET /albums` | – | `{"albums": [альбом + "photo_count"]}`, новые первыми |
| `POST /albums` | `{"title"}` (до 200) | `201` альбом |
| `GET /albums/{album}` | – | альбом + `sections` + `photos` |
| `PATCH /albums/{album}` | `{"title"}` | альбом; адрес галереи не меняется |

Альбом: `{"id", "title", "url", "published"}`. `url` – `null`, пока у аккаунта нет адреса.

Фото в `photos`: `{"id", "name", "section", "size", "sha256", "state"}`, в порядке галереи. `sha256` – `null`, пока фото
не обработано. `state`: `uploading`, `processing`, `ready`, `failed`, `rejected`.

## Разделы

Отдельной таблицы разделов нет: раздел – первая папка в имени фото (`Vakaras/IMG_1.jpg`). Пустой раздел есть только
в порядке разделов и гостям не виден. Имя раздела – до 100 знаков, без `/` и `\`, не `.` и не `..`.

| Запрос | Тело | Ответ |
|---|---|---|
| `POST /albums/{album}/sections` | `{"name"}` | `201` `{"sections": [...]}`; `200`, если такой уже есть |
| `PATCH /albums/{album}/sections` | `{"from", "to"}` | `{"sections": [...]}`; фото раздела переименовываются |
| `PUT /albums/{album}/sections/order` | `{"names": [...]}` | `{"sections": [...]}`; не названные идут после |

## Порядок и удаление

`PUT /albums/{album}/order` с `{"photo_ids": [...]}`: названные фото идут первыми в этом порядке, остальные – после них;
порядок альбома становится ручным. Подходит и для всего альбома, и для одного раздела. Фото в состоянии `failed` и
`rejected` не называть (`422`). Ответ – `{"photo_ids": [...]}` всего альбома.

`DELETE /albums/{album}/photos/{photo}` – в корзину ftdsk, как в кабинете (14 дней). `{"deleted": true}`, повторный
вызов – `{"deleted": false}`.

## Загрузка

1. `POST /albums/{album}/uploads`

   ```json
   {"name": "Vakaras/IMG_1.jpg", "size": 5242880}
   ```

   `name` – путь «раздел/файл» или просто файл (до 512), `size` – точный размер в байтах.

   `201`:

   ```json
   {"photo_id": "01J…", "name": "Vakaras/IMG_1.jpg", "state": "uploading",
    "upload": {"url": "https://…", "headers": {}, "expires_at": "2026-12-14T18:00:00+00:00"}}
   ```

   `200` с `"upload": null` – такой файл (имя и размер) уже принят, загружать нечего.

   Если имя занято другим файлом, новое фото ложится рядом под именем с номером (`IMG_1 (2).jpg`): берите `name` из
   ответа. Заменить фото можно только через `replace_photo_id`.

2. `PUT` файла на `upload.url` со всеми заголовками из `upload.headers`. `Content-Length` должен равняться `size`.
   Это запрос прямо в хранилище, без `Authorization`.

3. `POST /albums/{album}/uploads/{photo_id}/complete` → `{"photo_id", "name", "state": "processing"}`.
   Повторный вызов безопасен.

Ссылка истекла или загрузка прервалась – снова шаг 1 с теми же `name` и `size`: вернётся тот же `photo_id` и новая ссылка.

Хранилище ответило на `PUT` кодом `412` – объект уже есть. Тогда на шаге 3 передайте `{"sha256": "<hex файла>"}`.
При `409 checksum_mismatch` начните с шага 1.

### Повторная публикация (замена)

Шаг 1 с `replace_photo_id`:

```json
{"name": "IMG_1.jpg", "size": 5242880, "replace_photo_id": "01J…", "sha256": "<hex файла>"}
```

Новый файл получает имя, раздел, место в порядке и обложку старого. **`photo_id` в ответе новый – сохраните его**
вместо старого. Старое фото остаётся в галерее до успешного шага 3. Если `sha256` совпадает с сохранённым, ответ –
`200`, `"upload": null` и старый `photo_id`. Формат файла должен быть тем же (`extension_mismatch`).

Плагин экспортирует JPEG качества 92, sRGB, без GPS (D-431).

## Таблица `api_tokens` (Q-135)

| колонка | тип | зачем |
|---|---|---|
| `id` | ULID, PK | |
| `account_id` | ULID, FK → `accounts` | чей токен |
| `name` | string(60) | как фотограф назвал |
| `token_hash` | char(64), unique | SHA-256 токена; сам токен не хранится |
| `last_used_at` | timestamp, null | показываем в кабинете |
| `revoked_at` | timestamp, null | отозван; строка не удаляется |
| `created_at` | timestamp, null | |

Индекс `(account_id, revoked_at)`.
