# Ручная проверка main: один день, один проход

Для Sergej. Идти сверху вниз после того, как G4–G6 и PR из столбца «после PR» слиты в `main`. Каждый пункт: команда одной `&&`-цепочкой и что должно получиться. Если результат другой — остановиться и записать номер пункта.

Условия: `main` свежий (`git checkout main && git pull`), локально `make up`, почта в Mailpit http://localhost:8025, сайт http://localhost:8000. Пункты, которых в `main` ещё нет, помечены «после PR …»: пропускать, пока PR не слит.

Команды из этого файла автор не запускал: в среде, где он писал, нет Docker. Если команда не работает, это ошибка файла: поправить его в том же PR, где заметили.

После PR `subdomain-routing`: если вход на `localhost` не держится (кука `__Host-` по http), в `.env` поставить `FTDSK_COOKIE_PREFIX=` (пусто) и `SESSION_SECURE_COOKIE=false`, затем `make down && make up`. Так подсказывает `.env.example`. То же нужно для `ftdsk:smoke` (раздел 6): его HTTP-клиент не отправляет Secure-куки по http.

Админка (разделы 3 и 5): в `.env` поставить `ADMIN_ENABLED=true` и перезапустить `make up`; без этого `/admin/*` отвечает `404`.

## 0. База

`git checkout main && git pull && docker compose up -d --build --wait && curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/up`

Ожидаем `200` в конце (миграции выполняются при старте контейнера; `--wait` ждёт готовности, на свежем клоне первый запуск занимает несколько минут). Если `/up` ещё не отвечает, подождать минуту и повторить.

`make test && make lint`

Ожидаем: тесты зелёные, `pint` и `phpstan` без замечаний.

## 1. Регистрация, подтверждение, повтор

1. Открыть http://localhost:8000/registracija, ввести email `a1@example.com` и адрес `testfoto`, отметить условия, отправить. Ожидаем страницу «Patikrink paštą».
2. Достать ссылку из письма и открыть её в том же браузере: `curl -s http://localhost:8025/api/v1/message/latest | grep -o 'http://localhost:8000/login/[A-Za-z0-9_-]*' | head -1`
   Ожидаем одну ссылку. Открыть её, нажать кнопку: попадаем в кабинет `/app`, аккаунт подтверждён.
3. Повтор: на `/registracija` снова `a1@example.com` и `testfoto`. Ожидаем «адрес занят» с подсказкой про страницу входа. На `/login` ввести `a1@example.com`: в Mailpit приходит новое письмо.
4. Неподтверждённая регистрация и чистка: зарегистрировать `a2@example.com` / `testfoto2`, ссылку не открывать, затем
   `docker compose exec app php artisan ftdsk:prune-registrations`
   Ожидаем строку `registered in 24 h: N, deleted: 0, kept: M` (свежая регистрация не удаляется; удаляются неподтверждённые старше `register.unverified_days`).
5. Защита от занятых имён: `docker compose exec app php artisan ftdsk:check-reserved`
   Ожидаем «Visi esami adresai tinka.» либо перечень существующих адресов с причиной; ничего не меняется.
6. Служебные каталоги `public/` нельзя занять как адрес: на `/registracija` адрес `css` или `vendor` даёт «rezervuotas»; `js` и `fonts` — после PR `reserved-public-dirs`.
7. Алерт о всплеске регистраций, после PR `register-alert`: `docker compose exec app php artisan ftdsk:register-alert`
   Ожидаем `registered in 24 h: N, threshold: 20, alert: none`. Для проверки алерта нужны минимум две регистрации за сутки (пп. 1 и 4 их дают): в `.env` поставить `REGISTER_ALERT_THRESHOLD=1`, перезапустить `make up`, повторить: `alert: sent` один раз (сообщение смотреть в `docker compose logs app` или в Telegram, если он настроен), при повторе в те же сутки `alert: none`.
8. Смена адреса, после PR `slug-change`: в кабинете открыть `/app/address` (ссылка из кабинета — после PR полосы A). Ввести `Testfoto-Dva`: «Adresas pakeistas», в поле `testfoto-dva`. Ввести `admin`: ошибка «rezervuotas». После публикации первой галереи (раздел 2) страница `/app/address` без поля, с пояснением.
9. Письмо об окончании плана, после PR `plan-notice-locale`: письмо «перед окончанием» уходит только за 30 и 7 дней до `plan_until` (D-456), поэтому вручную его получить можно, поставив `plan_until` на сегодня+7 дней через tinker и запустив `docker compose exec app php artisan ftdsk:expire-plans`. Ожидаем `notices queued: 1`, письмо в Mailpit. Для аккаунта с `locale=en` письмо английское (`lang/en/plan.php`).

## 2. Поддомены и старые пути

После PR `subdomain-routing`, `subdomain-links`, `wildcard-tls`. Нужна опубликованная галерея: войти как `jonas` (`make invite ARGS="--slug=jonas"`, открыть ссылку, указать email), создать альбом, загрузить 2–3 jpg, дождаться «Paruošta».

`GAL=<адрес галереи из кабинета, последняя часть>; for u in "http://localhost:8000/jonas/$GAL" "http://jonas.localhost:8000/$GAL"; do curl -s -o /dev/null -w "$u %{http_code}\n" "$u"; done`

Ожидаем `200` и `200`: галерея открывается и по старому пути, и на поддомене.

`for p in login app admin/login registracija salygos pranesti; do curl -s -o /dev/null -w "subdomain /$p %{http_code}\n" http://jonas.localhost:8000/$p; done`

Ожидаем `404` везде: на поддомене доступна только галерея.

`for s in www admin mail; do curl -s -o /dev/null -w "$s %{http_code}\n" http://$s.localhost:8000/$GAL; done`

Ожидаем `404`: зарезервированные имена не работают как поддомены.

В браузере: открыть `http://jonas.localhost:8000/<GAL>`, нажать на фото, на «Atsisiųsti» (ZIP), сменить язык: всё остаётся на поддомене, ссылка «Pranešti» ведёт на основной адрес. Пароль на галерею (кабинет → доступ): на поддомене запрашивается пароль, после него возвращает на ту страницу, куда шёл гость.

Ссылки «поделиться» (кабинет → альбом → адрес галереи → «Kopijuoti nuorodą») по умолчанию старого вида `…/jonas/<GAL>`. Поддомены в ссылках включает `FTDSK_SUBDOMAIN_LINKS=true`: на проде он включён с первого деплоя, поэтому DNS и токен нужны заранее (раздел 7).

## 3. Лимиты, ftdsk+ и истечение, условия в админке

Администратор (нужен `ADMIN_ENABLED=true`): `docker compose exec app php artisan ftdsk:admin-create admin@example.com` (команда дважды спросит пароль и один раз покажет секрет TOTP; добавить его в приложение-аутентификатор), затем http://localhost:8000/admin/login.

1. ftdsk+ с датой: `make invite ARGS="--plan=plus --until=$(date -d '+2 days' +%F 2>/dev/null || date -v+2d +%F) --slug=plusfoto"`
   Приглашение ftdsk+ на своей странице спрашивает «El. paštas» (в английском браузере «Email»; Q-125): впиши любой свой тестовый адрес, например `plus@example.com`.
   Ожидаем ссылку. Открыть её, указать email. Тариф и дату окончания смотреть в админке: `/admin/accounts/…` (в кабинете их до PR `cabinet-plan` нет).
2. Условия в админке: `/admin` → Paskyros → `plusfoto`, блок «Paskyros sąlygos»: apimtis `20,5`, failas `2`, įrenginių `3`, свежий код. Ожидаем «Sąlygos išsaugotos.». На экране загрузки этого фотографа подсказка про предел файла 2 MB, в `/admin/log` строка `account_terms_changed` без текста заметки. Повторная отправка без изменений: «Nieko nepakeista.», без новой строки.
3. Истечение: админка не принимает прошедшую дату, поэтому поставить её через tinker: `docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('slug','plusfoto')->update(['plan_until'=>now()->subDay()->toDateString()]);"`, затем `docker compose exec app php artisan ftdsk:expire-plans`
   Ожидаем `expired: 1, notices queued: 0` (так считаются только письма за 30 и 7 дней; письмо «ftdsk+ baigėsi» приходит отдельно); в журнале `plan_expired`; загруженное осталось, новые загрузки идут по лимитам Free.
4. Кабинет с тарифом, лимитами и баннером окончания — после PR полосы A `cabinet-plan`.

## 4. Язык, реестр медиатипов, CSP

1. Язык: `curl -s http://localhost:8000/login | grep -o '<html lang="[a-z]*"'`
   Ожидаем `lt`; та же команда с `curl -s -H 'Accept-Language: en'` даёт `en`. С `LANDING_ENABLED=true`: `curl -s http://localhost:8000/en | grep -o '<html lang="[a-z]*"'` даёт `en`, цены вида «€19.90» (ftdsk+), «€0» (Free). Язык кабинета: `docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('slug','jonas')->update(['locale'=>'en']);"`, обновить `/app`, затем вернуть `'locale'=>null`. Подробно — в разделе «Английский».
2. Реестр типов: `docker compose exec app php artisan tinker --execute="echo implode(',', array_keys(config('ftdsk.media.types.image.extensions')));"`
   Ожидаем `jpg,jpeg,heic,png,tif,tiff`. Загрузить `.jpg` — проходит; `.mp4` — отклоняется как не тот тип. GIF, после PR `gif`: загрузка проходит, превью статичное, в просмотре анимация, в ZIP имя `.gif`.
3. CSP включён (S2b). В локальном `.env` строка `CSP_ENFORCE` должна быть `true` или отсутствовать. `curl -sI http://localhost:8000/login | grep -ic '^content-security-policy:' ; curl -sI http://localhost:8000/login | grep -ic '^content-security-policy-report-only:'`
   Ожидаем `1` и `0`. Затем в Chrome DevTools → Console пройти лендинг, регистрацию, кабинет, загрузку, галерею, админку: не должно быть сообщений «Refused to … Content Security Policy». Админку CI в Chrome не обходит.

## 5. Жалобы и блокировка, смена email, web size, ZIP

1. Жалоба: открыть `http://localhost:8000/pranesti?url=http://localhost:8000/jonas/<GAL>`, заполнить форму, отправить. Ожидаем подтверждение. В админке `/admin/reports` новая строка, в карточке видны имя и email пожаловавшегося и снимок галереи.
2. Блокировка: в карточке галереи `/admin/albums/…` заполнить «Faktai ir aplinkybės» и «Pagrindas», свежий код, «Užblokuoti galeriją». Ожидаем: `http://localhost:8000/jonas/<GAL>` показывает «Galerija neprieinama» и больше не отдаёт фото; фотографу ушло письмо (Mailpit) со ссылкой на галерею и текстом решения; в `/admin/log` строка `album_blocked`. «Nuimti blokavimą»: галерея снова открывается.
3. Смена email: `/admin/accounts/…` → смена email на `new@example.com`, свежий код. Письмо приходит на новый адрес: `curl -s http://localhost:8025/api/v1/message/latest | grep -o 'http://localhost:8000/login/email/[A-Za-z0-9_-]*' | head -1`
   Открыть ссылку, подтвердить. Ожидаем: старые устройства фотографа разлогинены, вход идёт на новый адрес, старый адрес получил только уведомление.
4. Web-размер: `PH=<id фото из адреса просмотра>; curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' http://localhost:8000/jonas/$GAL/$PH/web`
   Ожидаем `302` на адрес превью `…/view` или `…/web` (файл `.jpg`). Для закрытой паролем галереи без пароля — редирект на галерею.
5. ZIP: на странице `/jonas/<GAL>/zip` нажать «Atsisiųsti», сохранить части. `unzip -t ~/Downloads/<часть>.zip && unzip -l ~/Downloads/<часть>.zip | tail -1`
   Ожидаем `No errors detected` и число файлов равно числу фото. Выбор «web-размер» в ZIP — после PR `zip-web-size`.

## 6. Тесты и сервер из облака

`docker compose exec app php artisan ftdsk:smoke --url=http://localhost:8000`

Ожидаем зелёные строки по шагам (приглашение, альбом из 3 файлов, превью, галерея, скачивание); «Dvi kopijos» (вторая копия) при `ARCHIVE_COPY_ENABLED=false` печатает `SKIP second copy`, это нормально. Команда оставляет аккаунт `smoke-…` и три файла в хранилищах; на проде их можно убрать вручную.

## 7. Прод (делает Sergej на сервере)

1. Проверка загрузки в настоящий OVH (S1). Ждём `403`, затем `200`; объект остаётся под `o/_probe/`, удалить в панели OVH:
   `cd /srv/ftdsk && T=$(basename "$(readlink -f current)") && URL=$(FTDSK_TAG=$T docker compose --project-directory /srv/ftdsk -f releases/$T/compose.prod.yaml run --rm -T --no-deps app php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo $a->make(App\Storage\OriginalStore::class)->uploadUrl("o/_probe/len-".time(), 1000, now()->addMinutes(5));' | tail -n1) && head -c 2000 /dev/zero > /tmp/p2000 && head -c 1000 /dev/zero > /tmp/p1000 && echo "2000 байт, ждём 403:" && curl -s -o /dev/null -w '%{http_code}\n' -X PUT --data-binary @/tmp/p2000 "$URL" && echo "1000 байт, ждём 200:" && curl -s -o /dev/null -w '%{http_code}\n' -X PUT --data-binary @/tmp/p1000 "$URL"`
   Две `200` значат, что OVH не проверяет размер загрузки: записать.
2. Два домена: `ftdsk.com` — лендинг, вход, кабинет, оплата, письма; `ftd.sk` — галереи (`<адрес>.ftd.sk`). **До первого деплоя**: A-записи в Cloudflare без проксирования (`ftdsk.com`, `www.ftdsk.com`, `ftd.sk`, `www.ftd.sk`, `*.ftd.sk`), токен Cloudflare в `/srv/ftdsk/caddy.env` и `.env` по `.env.production.example` (`FTDSK_ROOT_DOMAIN`, `FTDSK_SUBDOMAIN_LINKS=true`, `TLS_MODE=cloudflare`). Там же, до первых загрузок, CORS: бакет OVH — `PUT`, `GET` и `HEAD` для `https://ftdsk.com` (кабинет грузит файлы прямо в OVH), `GET` для `https://*.ftd.sk`; Bunny — `GET` для обоих. Без токена Caddy не запустится, без `FTDSK_ROOT_DOMAIN` деплой остановится.
3. Сертификаты и переадресации после деплоя:
   `for u in https://ftdsk.com/up https://www.ftdsk.com/login https://ftd.sk/login https://www.ftd.sk/login https://ftdsk.com/jonas/test https://test-slug.ftd.sk/; do curl -sS -o /dev/null -w "$u %{http_code} verify=%{ssl_verify_result} %{redirect_url}\n" "$u"; done`
   Ожидаем `verify=0` везде и по порядку: `200`; `301 https://ftdsk.com/login`; `301 https://ftdsk.com/login`; `301 https://ftd.sk/login`; `302 https://jonas.ftd.sk/test`; `404`. Новая ссылка «поделиться» в кабинете — вида `https://<адрес>.ftd.sk/<галерея>`. Сервер без `SESSION_DOMAIN` и без `SESSION_SECURE_COOKIE=false` (иначе приложение не запустится: защита от тихой поломки кук `__Host-`).
4. Лендинг: `LANDING_ENABLED=true` в `.env` сервера включает Sergej (D-351) после п. 1–3 и регистрации на проде; затем `deploy.sh --restart`. Проверка: `curl -s -o /dev/null -w '%{http_code}\n' https://ftdsk.com/` даёт `200`; кнопка «Pradėti nemokamai» ведёт на `/registracija` (другой адрес — только если задан `LANDING_SIGNUP_URL`).
5. CSP: включён по умолчанию (S2b). Если в `/srv/ftdsk/.env` осталась строка `CSP_ENFORCE=false`, заменить и перезапустить: `ssh deploy@SERVER "sed -i 's/^CSP_ENFORCE=.*/CSP_ENFORCE=true/' /srv/ftdsk/.env && sh /srv/ftdsk/current/deploy.sh --restart"`. Проверка: `curl -sI https://ftdsk.com/login | grep -i '^content-security-policy'` (без `-report-only`). Затем на настоящих OVH и Bunny с открытой консолью: загрузить 3 фото, открыть галерею, на телефоне «сохранить фото» — отказов CSP нет. Если есть — `CSP_ENFORCE=false`, перезапуск, записать строку из консоли.

## Banga 1: galerijos pagrindai (po PR #143–#151)

Reikia aplanko su 5–6 savo nuotraukomis: du poaplankiai `1 Ceremonija` ir `2 Vakarėlis`, viena nuotrauka šaknyje. Įkelti jį į naują galeriją ir ją paskelbti.

1. Pavadinimas ir data: kabinete atidaryti galeriją → „Pavadinimas ir data“, pakeisti abu, „Išsaugoti“. Galerijoje (kitame lange) nauji pavadinimas ir data, adresas tas pats.
2. Skyriai: galerijoje nuotrauka iš šaknies viršuje be antraštės, toliau „1 Ceremonija“ ir „2 Vakarėlis“ su inkarais viršuje.
3. Tvarka: „Nuotraukų tvarka“ → „Pagal failo vardą“, galerija persirikiuoja. Pažymėti paskutinę skyriaus nuotrauką → „Į pradžią“: ji skyriaus pirma, režimas „Rankinė“. Antrą skyrių pakelti „Aukštyn“: galerijoje jis pirmas.
4. Vienodi vardai: pakeisti vienos nuotraukos turinį (pvz., pasukti ir išsaugoti tuo pačiu vardu) ir įkelti. Klausiama „Palikti abi / Pakeisti senąsias / Šių neįkelti“. Po „Palikti abi“ atsiranda „… (2)“. Tą patį failą įkėlus dar kartą nieko neklausiama ir niekas neįkeliama.
5. Trynimas: ištrinti vieną nuotrauką (žymėjimas, „Suprantu“, „Ištrinti pažymėtas“). Galerijoje jos nebėra, meniu „Šiukšlinė“ ji yra; „Atkurti pažymėtas“ grąžina.
6. Galerijos trynimas: „Ištrinti galeriją“ → galerijos adresas nebeatsidaro; „Šiukšlinė“ → „Atkurti“ → atsidaro.
7. Telefone (po #141 ir #151): `/zip` rodo dydžio pasirinkimą; web dydžio ZIP atsisiunčia vardu `…-web.zip`.
8. Pakvietimas (po `invite-terms-accepted`): `make invite`, atidaryti nuorodą, „Pradėti“ (angliškoje naršyklėje – „Start“); admin žurnale yra `terms_accepted` šiai paskyrai.
9. Ilgos formos (po `max-input-vars`): `docker compose exec app php -r 'echo ini_get("max_input_vars"), PHP_EOL;'` → `10000`.

## Šiukšlinė ir fizinis ištrynimas (po PR `trash-purge`)

Vietoje. Į `.env`: `FTDSK_TRASH_PURGE=false` (numatyta).

1. Kabinete ištrinti vieną nuotrauką, tada: `docker compose exec app php artisan ftdsk:purge-trash --dry-run`
   Ką tik ištrinta dar neskaičiuojama: `photos: 0`. `ftdsk:purge-trash` be `--dry-run` atsako `nothing erased from the trash`.
   Senos duomenų bazės kopijos (`database dumps: N`) ir pasibaigusių eksportų duomenų failai (`exports: N`, D-502) trinami ir su išjungtu jungikliu.

Gamyboje. 2 punktas – prieš išleidžiant eksporto failų trynimą (D-502): jis veikia iškart, be jungiklio, o su įjungtomis versijomis failas su svečių adresais liktų. Kiti – prieš įjungiant `FTDSK_TRASH_PURGE` (vieną kartą):

2. OVH: kibire išjungtos versijos (versioning), o programos rakto politika leidžia `DeleteObject`.
3. Hetzner Storage Box: automatiniai momentiniai vaizdai (snapshots) laikomi ne ilgiau kaip 45 dienas (60 dienų skaičiuojama nuo ištrynimo, o 14 jų praeina šiukšlinėje); rankiniai senesni ištrinti.
4. Bunny pull zonos talpyklos galiojimas ne ilgesnis kaip 45 dienos. Po pirmo tikro ištrynimo Bunny skydelyje patikrinti, kad nuotraukos aplanko `p/{albumas}/{nuotrauka}/` nebėra.
5. OVH kibirui lifecycle taisyklė: nebaigtus multipart įkėlimus nutraukti po 7 dienų (`AbortIncompleteMultipartUpload`), kitaip nutrūkusių ZIP gabalai lieka.
6. Serveryje: `ssh deploy@SERVER 'cd /srv/ftdsk && docker compose -p ftdsk exec app php artisan ftdsk:purge-trash --dry-run'`
   Peržiūrėti skaičius; tik tada į `.env` įrašyti `FTDSK_TRASH_PURGE=true` ir paleisti `deploy.sh --restart`.

## RAW (po PR `raw-r1` … `raw-r5`)

Paskyrai reikia ftdsk+: `docker compose exec app php artisan ftdsk:invite --plan=plus --slug=rawfoto`. Kompiuterio Chrome arba Edge. На странице приглашения впиши любой тестовый email (Q-125).

Vietoje, kasdienis kelias:

1. Galerija → „RAW failai“, pasirinkti aplanką su keliais savo RAW ir vienu JPEG. Ekrane: „Visi failai įkelti.“, „Praleista ne RAW failų: 1“; po „Atnaujinti sąrašą“ visi „Paruošta“.
2. Palaukti, kol fono eilė apskaičiuos sumas (kelios minutės; anksčiau prie failų bus „NEPATIKRINTA“). Tas pats aplankas dar kartą: „Tikrinama, ar jau įkelti failai sutampa“, paskui „Naujų failų nėra“. Tada vieną failą pakeisti to paties dydžio turiniu (`printf 'X' | dd of=FAILAS bs=1 seek=100 conv=notrunc`, tik kopijoje) ir pasirinkti dar kartą: prie jo „NEĮKELTA: tokiu vardu ir dydžiu jau įkeltas kitas failas“.
3. „Atsisiųsti visus į aplanką“ į tuščią aplanką: „Visi failai atsisiųsti.“; antrą kartą – tas pats, niekas nesiunčiama.
4. Vieną failą ištrinti, atkurti šiukšlinėje; pasiekti, kad 14 dienų terminas jo nepaliestų (`ftdsk:purge-trash --dry-run` rodo `RAW files: 0`).
5. Galerijai nuolatinis slaptažodis, įjungti „Leisti galerijos svečiams atsisiųsti RAW“, „Nuoroda svečiams“ atidaryti privačiame lange: slaptažodis, tada tas pats atsisiuntimas.

Priėmimas gamyboje (D-355, iki jo RAW viešai nežadamas). Failai sintetiniai – svetimų nuotraukų ir vestuvių archyvo nekeliame. 1000 failų po 100 MB (apie 100 GB, tiek pat vietos dar kartą atsisiuntimui):

6. Sugeneruoti (Mac ar Linux): `mkdir -p raw-test && cd raw-test && for i in $(seq -w 1 1000); do (printf '\000\000\000\030ftypcrx \000\000\000\001'; head -c 104857600 /dev/urandom) > IMG_$i.CR3; done`
7. Įkelti aplanką `raw-test`; įpusėjus minutei išjungti tinklą, paskui uždaryti skirtuką ir pasirinkti tą patį aplanką. Laukiama: 1000 „Paruošta“, dublių nėra.
8. Atsisiųsti į tuščią aplanką `raw-back`; taip pat nutraukti tinklą ir uždaryti skirtuką. Laukiama: 1000 failų.
9. Sutikrinti: `diff <(cd raw-test && find . -type f -exec shasum -a 256 {} + | sort -k2) <(cd raw-back && find . -type f -exec shasum -a 256 {} + | sort -k2) && echo SUTAPO`
10. Užrašyti laiką į abi puses (Q-041) ir pagal OVH sąskaitą – išeinantį srautą (Q-100).
11. Vienas beta fotografas pakartoja 1–3 su savo RAW (Q-108).

ftdsk+ pabaiga (vietoje):

12. `docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('slug','rawfoto')->update(['plan_until'=>now()->subDay()]);"`, tada `docker compose exec app php artisan ftdsk:expire-plans`. RAW puslapyje – data, kada failai bus ištrinti (po 90 dienų); įkėlimo nebėra, atsisiųsti galima.
13. Grąžinti ftdsk+ administravime (pasirinkti planą ftdsk+, ne tik datą): data dingsta.

Trynimas pagal datą išjungtas, kol `.env` nėra `FTDSK_RAW_EXPIRY_PURGE=true` (ir `FTDSK_TRASH_PURGE=true`). Įjungti galima tik kai:
- serveryje jau išleista `/salygos` versija su sakiniu apie RAW trynimą po 90 dienų (Q-122), o priėmusiems senąjį tekstą apie tai parašyta.

Ciklo „ištrinti ir atkurti“ nebėra (D-413): atkūrimas terminą atideda daugiausia 28 dienomis po pirminio (`accounts.raw_erase_limit`), o likus parai iki tos ribos RAW nebeatkuriami.

Prieš įjungiant pirmą kartą: terminai, praėję kol jungiklis buvo išjungtas, būtų įvykdyti tą pačią naktį be naujo laiško. Atidėti juos 31 dienai:
`docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('raw_erase_after','<=',now()->addDays(31))->update(['raw_erase_after'=>now()->addDays(31),'raw_erase_limit'=>null]);"`

## Sąlyginis įkėlimas (po PR `s1b`)

Kol kibiro CORS neleidžia antraštės `If-None-Match`, `.env` palikti `ORIGINALS_CONDITIONAL_PUT=false`.

1. Patikrinti CORS (vietoj SERVER – adresas): atsakyme `access-control-allow-headers` turi būti `if-none-match` arba `*`.
   `ssh deploy@SERVER 'E=$(grep ^ORIGINALS_ENDPOINT= /srv/ftdsk/.env | cut -d= -f2- | tr -d "\047\042") && B=$(grep ^ORIGINALS_BUCKET= /srv/ftdsk/.env | cut -d= -f2- | tr -d "\047\042") && curl -s -i -X OPTIONS "$E/$B/x" -H "Origin: https://ftdsk.com" -H "Access-Control-Request-Method: PUT" -H "Access-Control-Request-Headers: if-none-match" | head -12'`
2. Įjungti:
   `ssh deploy@SERVER "sed -i '/^ORIGINALS_CONDITIONAL_PUT=/d' /srv/ftdsk/.env && printf '\nORIGINALS_CONDITIONAL_PUT=true\n' >> /srv/ftdsk/.env && sh /srv/ftdsk/current/deploy.sh --restart"`
3. Įkelti nuotrauką ir RAW. Naršyklės „Network“: PUT į saugyklą turi antraštę `If-None-Match: *` ir atsakymą 200.
4. Svarbiausia, nes be šito apsaugos nėra arba įkėlimas sukasi be galo: „Network“ ant to PUT dešiniu klavišu → „Copy as fetch“,
   įklijuoti į to paties puslapio „Console“, gale pridėjus `.then(r => r.status)`. `fetch` neturi failo, todėl prieš tai
   pridėti `body: new Blob([new Uint8Array(N)])`, kur N – to failo dydis baitais. Turi grąžinti **412**. Jei 200 – saugykla
   antraštės nepaiso; jei „CORS error“ – 412 naršyklė nemato. Abiem atvejais grąžinti `false`.
   Pastaba: šis bandymas su 200 perrašo bandomąjį failą, todėl daryti su nereikalinga nuotrauka.
5. Jei įkėlimas sustoja – grąžinti `false` ir paleisti `deploy.sh --restart`.

## Peržiūrų adresų terminas (Q-067)

Порядок важен: сначала ключ в `.env`, потом переключатель в Bunny. Наоборот — фото перестанут открываться у всех.

1. Bunny → CDN → Pull Zone → Security → Token Authentication: скопировать ключ, переключатель пока **не** включать. Там же, в Caching: «Vary Cache» по URL Query String выключен (иначе каждый день кэш собирается заново).
2. `BUNNY_TOKEN_KEY=<ключ>` в `/srv/ftdsk/.env`, затем `sh /srv/ftdsk/current/deploy.sh --restart`.
3. Открыть галерею: в адресах фото есть `?token=HS256-…&expires=…`, фото видны.
4. Не раньше чем через сутки после шага 2, вечером: у страниц, открытых до него, адреса ещё без подписи, и после включения их фото не догрузятся до обновления. Включить Token Authentication в Bunny. Обновить галерею: фото видны. Проверить кабинет, просмотр одного фото, «Web size», ZIP выбранного и карточку ссылки в WhatsApp.
5. Адрес фото без части после `?` отвечает `403`:
   `curl -s -o /dev/null -w '%{http_code}\n' "https://<BUNNY_HOST>/p/<ALBUM_ID>/<PHOTO_ID>/view-<HASH>.jpg"`

Откат: выключить Token Authentication в Bunny. Ключ в `.env` при этом не мешает.

**Перед `deploy.sh --rollback` на выпуск без этой правки и перед удалением `BUNNY_TOKEN_KEY` сначала выключить Token Authentication в Bunny.** Иначе все фото ответят `403`, а сам откат этого не заметит.

## Скачивание избранного и раздела: CORS `GET` (OVH и Bunny)

После включения срока (раздел выше) адрес для команд Bunny ниже берётся целиком, вместе с `?token=…&expires=…`, из заголовка `Location` ответа `{g}/{photo}/web`: у каждого файла своя подпись.

Браузер сам качает оригиналы из OVH (по подписанной ссылке из `{g}/{photo}/download`) и web-версии из Bunny (редирект с `{g}/{photo}/web`), поэтому на обоих хостах нужен CORS `GET` для `https://ftdsk.com` и `https://*.ftd.sk` (гости смотрят галереи на поддоменах). Панели Bunny и OVH настраивает Sergej.

1. **OVH Object Storage** — проверить CORS `GET` и для `ftdsk.com`, и для поддомена (в ответе должен быть соответствующий `access-control-allow-origin` и `GET` в `access-control-allow-methods`):
   `curl -s -i -X OPTIONS "https://<OVH_ENDPOINT>/<BUCKET>/x" -H "Origin: https://ftdsk.com" -H "Access-Control-Request-Method: GET" | head -12`
   `curl -s -i -X OPTIONS "https://<OVH_ENDPOINT>/<BUCKET>/x" -H "Origin: https://<SLUG>.ftd.sk" -H "Access-Control-Request-Method: GET" | head -12`
2. **Bunny Pull Zone** — сначала сделать обычный `GET` **без** `Origin` (прогреть кэш), затем `GET` с `Origin` основного домена и поддомена (проверить `access-control-allow-origin` и `vary: Origin`, чтобы кэш без заголовка не ломал `fetch()`):
   `curl -s -o /dev/null "https://<BUNNY_HOST>/p/<ALBUM_ID>/<PHOTO_ID>/web-<HASH>.jpg"`
   `curl -s -D - -o /dev/null "https://<BUNNY_HOST>/p/<ALBUM_ID>/<PHOTO_ID>/web-<HASH>.jpg" -H "Origin: https://ftdsk.com" | grep -i -E "^HTTP/|access-control-allow-origin|vary"`
   `curl -s -D - -o /dev/null "https://<BUNNY_HOST>/p/<ALBUM_ID>/<PHOTO_ID>/web-<HASH>.jpg" -H "Origin: https://<SLUG>.ftd.sk" | grep -i -E "^HTTP/|access-control-allow-origin|vary"`
3. **Проверка на iPhone (Safari) и Android (Chrome)**: открыть галерею с ≥ 25 фото (и с суммарным весом > 200 МБ), отметить или выбрать раздел → нажать «Atsisiųsti» → «Paruošti 1–20» (в Chrome на Android «Paruošti 1–10»: он принимает не больше 10 файлов и 50 МБ за раз) → дождаться прогресса → отменить системное меню (убедиться, что пачка остаётся готовой) → «Išsaugoti 1–20» → сохранить в Фото → следующая пачка. Проверить `original`, `web`, PIN, email, пропуск HEIC на Android и отсутствие CSP-ошибок в консоли.

## Избранное и «выберите N»

Подготовка для этого и следующих разделов: `make invite ARGS="--slug=v1foto --plan=plus"`, открыть ссылку, указать `v1foto@example.com`, загрузить папку с двумя подпапками, всего 6–8 фото, дождаться публикации.

«Новый гость» — закрыть **все** приватные окна Chrome и открыть одно новое: приватные окна делят одну сессию, поэтому второе окно рядом — тот же гость. Сначала нажать `LT` внизу галереи: язык берётся из браузера, а тексты ниже литовские.

1. Новый гость: нажать сердечко на фото. Окно «Tavo el. paštas», ввести `ona@example.com`. Отметить ещё два. Обновить страницу: все три сердечка на месте, «Rodyti pažymėtas» оставляет только их.
2. Кабинет → галерея → «Svečiai ir atrankos»: `ona@example.com`, «Pažymėta: 3». Писем нет (http://localhost:8025): отметки без «Pateikti» никому не пишут.
3. Там же «Paprašyti atrankos»: `jonas@example.com`, 3 фото, пометка «Albumui». Новый гость нажимает сердечко и вводит этот адрес: видна пометка и счётчик `1 / 3`. Отметить ещё два. Четвёртое сердечко не ставится: «Jau pažymėta 3 iš 3».
4. «Pateikti» → «Taip, pateikti». Сердечки больше не меняются. В Mailpit одно письмо «Svečias pateikė atranką». В кабинете «Leisti keisti»: после обновления страницы гость снова может менять отметки.
5. Гость снова отправляет список. Удалить в кабинете одно отмеченное фото: у `jonas@example.com` «Ištrintų nuotraukų: 1». Восстановить из «Šiukšlinė»: отметка вернулась.
6. Телефон (iPhone и Android), на проде с тестовой галереей: двойное касание ставит сердечко, нижняя панель не закрыта строкой браузера. Локально не проверить: сайт и хранилище открываются только на `localhost`.

## Email перед скачиванием

1. «Svečiai ir atrankos» → «Kada klausti svečio el. pašto» → «Prieš bet kokį atsisiuntimą…», сохранить. Новый гость открывает фото и скачивает «Spausdinimui»: сначала окно с email. Ввести `rasa@example.com`: файл скачивается.
2. Новый гость на странице ZIP: без адреса скачать нельзя. Ввести тот же `rasa@example.com`: можно. В «Svečiai» у этого адреса «Atsisiųsta spausdinimui: 1» и «Atsisiuntė ZIP».
3. Вернуть «Kai pirmą kartą pažymi nuotrauką», сохранить: новый гость скачивает без вопросов.

## PIN на скачивание

1. Галерея → доступ → «PIN atsisiuntimui» → «Atsitiktinis PIN»: «Dabar: PIN …». Новый гость видит фото и ставит сердечки, а при скачивании — окно «Atsisiuntimo PIN». Неверный PIN: «PIN neteisingas.». Верный: файл скачивается, второй раз PIN не спрашивается, ZIP тоже открыт. Окно не закрывать, оно нужно в п. 3.
2. Скачивание без PIN, в другом браузере (например, Firefox, новое приватное окно). «Daugiau nustatymų» → «Pavienes nuotraukas galima atsisiųsti be PIN» → «Išsaugoti PIN»: одно фото скачивается без PIN, ZIP — только с PIN. Снять эту отметку, поставить «Nuotraukas telefonui ir socialiniams tinklams…» → «Išsaugoti PIN»: фото для телефона без PIN, для печати с PIN.
3. Нажать «Atsitiktinis PIN»: число сменилось. Гость из п. 1 обновляет страницу и должен ввести новый.
4. Перебор: 10 неверных PIN подряд, на следующий ответ «Per daug bandymų…». Снять раньше срока: `docker compose exec app php artisan cache:clear`
5. «Išjungti PIN»: новый гость скачивает, ничего не вводя.

## Слайдшоу

1. Гость → «Peržiūrėti»: полный экран, фото меняются сами каждые 5 с. Выбрать 8 и 10 с. «Pristabdyti» останавливает, «Tęsti» продолжает. Клавиатура: пробел, стрелки, Esc.
2. «Peržiūrėti» рядом с названием раздела: только фото раздела; «Visa galerija» показывает всё.
3. Телефон, на проде: свайпы в обе стороны, поворот экрана.

## Lightroom

Нужен Lightroom Classic на Mac. Шаги и ожидания — `integrations/lightroom/README.md`: «Установка», «Проверить за 5 минут», «Проверка разделов, порядка и корзины», «Проверка выбора гостей», «Язык» (после PR `lightroom-lt`). Аккаунт `v1foto` подходит, приглашение из п. 2 README не нужно. Плагин скачать в кабинете → «Lightroom».

1. Пройти все шаги README по порядку, записать номер первого, где результат другой.
2. Проверить, что плагин и `main` одной версии: `unzip -p public/downloads/ftdsk-lightroom-*.zip ftdsk.lrplugin/Info.lua | grep VERSION && grep -n 'pluginVersion =' config/ftdsk.php`
   Ожидаем одинаковые числа.
3. Без ftdsk+ загрузка отклоняется с понятным текстом, токен остаётся: `docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('slug','v1foto')->update(['plan_until'=>now()->subDay()->toDateString()]);" && docker compose exec app php artisan ftdsk:expire-plans`, затем «Publish» в Lightroom. Вернуть: `docker compose exec app php artisan tinker --execute="App\Models\Account::query()->where('slug','v1foto')->update(['plan'=>'plus','plan_until'=>now()->addYear()->toDateString()]);"`

## Выгрузка всех альбомов

1. Кабинет → «Atsisiųsti visus albumus» → кнопка. «Ruošiame…», страницу можно закрыть. Не ждать расписания: `docker compose exec app php artisan ftdsk:reconcile-zips && docker compose exec app php artisan ftdsk:prepare-exports`
   Ожидаем `ready: 1, waiting: 0, failed: 0`; `waiting: 1` — ZIP ещё собирается, повторить через минуту; все нули — расписание уже подготовило выгрузку само, обновить страницу.
2. Письмо «Tavo albumai paruošti atsisiųsti». На странице части ZIP по каждой галерее и «Duomenys (JSON)»; срок ссылок — 7 дней. Скачать всё: `unzip -t` без ошибок, число файлов равно числу фото, в JSON есть разделы и отметки `ona@example.com`.
3. RAW и галереи из корзины в выгрузку не входят. Новой выгрузки сразу попросить нельзя: «Kitą kartą eksporto galėsi paprašyti …» (30 дней).

## Оплата в test-режиме Stripe

Настоящих денег нет. Нужны два окна терминала в папке проекта и Stripe CLI: `brew install stripe/stripe-cli/stripe && stripe login` (в браузере выбрать тестовый аккаунт MB Jodian).

Проверить настройки в `.env`: `grep -cE '^(STRIPE_SECRET=sk_test_|STRIPE_PRICE_(MONTH|YEAR)(_INVITED)?=price_|LANDING_COMPANY_CODE=.|LANDING_COMPANY_ADDRESS=")' .env`

Ожидаем `7`. Если меньше — один раз выполнить цепочку. Она спросит тестовый ключ (Stripe Dashboard того же аккаунта → Developers → API keys → Secret key, начинается с `sk_test_`; при вводе не виден), создаст четыре цены (19,90 € в месяц и 199 € в год, обычные и для приглашённых) и впишет всё в `.env` с выдуманными реквизитами фирмы. Потом повторить проверку:

`printf 'sk_test_: ' && read -rs K && echo && price() { stripe prices create --api-key "$K" --currency eur --unit-amount "$1" -d "recurring[interval]=$2" -d "product_data[name]=ftdsk+" | grep -o 'price_[A-Za-z0-9]*' | head -1; } && grep -vE '^(STRIPE_SECRET|STRIPE_PRICE_[A-Z_]+|LANDING_COMPANY_(CODE|ADDRESS))=' .env > /tmp/ftdsk-env && printf '\nSTRIPE_SECRET=%s\nSTRIPE_PRICE_MONTH=%s\nSTRIPE_PRICE_MONTH_INVITED=%s\nSTRIPE_PRICE_YEAR=%s\nSTRIPE_PRICE_YEAR_INVITED=%s\nLANDING_COMPANY_CODE=000000000\nLANDING_COMPANY_ADDRESS="Testo g. 1, Vilnius"\n' "$K" "$(price 1990 month)" "$(price 1990 month)" "$(price 19900 year)" "$(price 19900 year)" >> /tmp/ftdsk-env && cat /tmp/ftdsk-env > .env && rm /tmp/ftdsk-env; unset K`

Первое окно: включить покупку и слушать события. Не закрывать, пока идёт раздел:

`S=$(stripe listen --print-secret) && grep -vE '^(FTDSK_BILLING_ENABLED|STRIPE_WEBHOOK_SECRET)=' .env > /tmp/ftdsk-env && printf '\nFTDSK_BILLING_ENABLED=true\nSTRIPE_WEBHOOK_SECRET=%s\n' "$S" >> /tmp/ftdsk-env && cat /tmp/ftdsk-env > .env && rm /tmp/ftdsk-env && docker compose restart app worker scheduler && docker compose up -d --wait && stripe listen --forward-to localhost:8000/api/stripe/webhook`

Второе окно — для всех команд ниже. Аккаунт Free: `make invite ARGS="--slug=pirkejas"`, открыть ссылку, в кабинете вписать email `pirkejas@example.com`. Дальше http://localhost:8000/app/billing.

1. Покупка: частное лицо, имя, Литва, помесячно. Без отметок не пускает. С отметками → страница Stripe. Записать, если там предлагается что-то кроме карты (Q-138). `4242 4242 4242 4242`, любой будущий срок и CVC. Возврат: «Laukiame mokėjimo patvirtinimo…», в окне `stripe listen` у всех событий `[200]`, затем на `/app/billing` «Mėnesinė prenumerata», «ftdsk+ galioja iki …», «Kitas nuskaitymas: …».
2. Счёт: `docker compose exec app php artisan ftdsk:invoice-pdfs`. Одно письмо с PDF: литовский, 19,90 €, номер `FTD-…`, пометка «JUODRAŠTIS», реквизиты MB Jodian. Тот же документ в списке счетов кабинета.
3. Повтор события не создаёт второй счёт: `stripe events resend "$(stripe events list --type invoice.paid --limit 1 | grep -o 'evt_[A-Za-z0-9]*' | head -1)"`. В `stripe listen` снова `invoice.paid` и `[200]`, на `/app/billing/invoices` по-прежнему один документ.
4. «Pereiti prie metinės prenumeratos»: «Nuo … prenumerata taps…», 199 €; «Atšaukti perėjimą» возвращает как было.
5. «Pakeisti kortelę», карта `5555 5555 5555 4444`: через минуту «Kortelė: …» с `4444`. Денег не списано.
6. «Atšaukti ftdsk+»: «ftdsk+ veiks iki …, daugiau nuskaitymų nebus». «Tęsti ftdsk+» возвращает подписку.
7. Отказ: «Atsisakyti per 14 dienų» показывает сумму → «Taip, atsisakau». ftdsk+ закончился сразу, письмо «Gavome tavo pareiškimą…», в Stripe возврат на ту же сумму. `docker compose exec app php artisan ftdsk:invoice-pdfs`: второй документ `FTDK-…` со знаком минус.
8. Фирма: второй аккаунт `make invite ARGS="--slug=pirkejas2"`, email `pirkejas2@example.com`, «Perku kaip įmonė…»: код и адрес обязательны, кнопки отказа после покупки нет, реквизиты фирмы на PDF.
9. Спор по карте: третий аккаунт `make invite ARGS="--slug=pirkejas3"`, email `pirkejas3@example.com`, карта `4000 0000 0000 0259`. ftdsk+ включается, затем приходит `charge.dispute.created`: в админке у аккаунта отметка о споре, новая покупка закрыта.
10. Месячный отчёт: `/admin/accounting`, свежий код, текущий месяц. В CSV счета, кредитный документ с минусом и платежи Stripe с комиссией.

Здесь не проверить: продление, неудачное списание и письма о нём. Для них нужны test clocks Stripe.

Выключить: `grep -v '^FTDSK_BILLING_ENABLED=' .env > /tmp/ftdsk-env && printf '\nFTDSK_BILLING_ENABLED=false\n' >> /tmp/ftdsk-env && cat /tmp/ftdsk-env > .env && rm /tmp/ftdsk-env && docker compose restart app worker scheduler && docker compose up -d --wait`
Ожидаем: `/app/billing` отвечает `404`, список счетов `/app/billing/invoices` открывается.

## Английский

1. После оплаты в браузере открыт кабинет другого аккаунта, поэтому войти заново: в приватном окне на `/login` запросить ссылку для `v1foto@example.com` и открыть её там же. «Profilis» → «Kalba / Language» → «English» → «Išsaugoti»: та же страница сразу английская, сверху «Saved.». Запросить ещё одну ссылку для `v1foto@example.com` в другом браузере: письмо английское.
2. Пройти список альбомов, альбом, загрузку, доступ, гостей, корзину, профиль, Lightroom, выгрузку. Литовских слов нет, кроме названий и текстов, которые ввёл сам. В «Guests» у `jonas@example.com` нажать «Allow changes».
3. Включить PIN и email перед скачиванием. Новый гость (другой браузер) нажимает `EN` внизу галереи: английские сама галерея, просмотр, окна email и PIN, ZIP. Язык держится после обновления страницы. Ввести `jonas@example.com` и отправить список: письмо фотографу английское. PIN и email вернуть как было.
4. Оплата (покупка включена цепочкой первого окна из раздела «Оплата в test-режиме Stripe», потом снова выключить). Новый аккаунт Free: `make invite ARGS="--slug=pirkejas4"`, открыть ссылку в обычном окне (не в приватном, где кабинет `v1foto`), вписать email `pirkejas4@example.com`, в «Profilis» выбрать «English» и сохранить. На `/app/billing` форма английская, цены «€19.90 per month» и «€199 per year». Купить как частное лицо картой `4242 4242 4242 4242`: на экране подписки кнопки «Cancel ftdsk+» и «Withdraw within 14 days». В этом же окне открыть `/salygos`: страница на английском, даже если браузер на литовском, в п. 5.5 и 12.1 кнопки названы так же. Счёт PDF остаётся литовским (так решено, B12).
5. Вернуть: в приватном окне, в кабинете `v1foto`, «Profile» → «Language» → «Lithuanian» → «Save»: страница сразу литовская.
6. Страницы до входа. Закрыть **все** приватные окна (они делят одну сессию), поставить в Chrome английский первым в списке языков (`chrome://settings/languages`), открыть одно новое приватное окно: `/login` и новое приглашение (`make invite`) английские. Нажать в приглашении «Start»: кабинет литовский, потому что язык в профиле ещё не выбран. Снова закрыть все приватные окна, поставить первым литовский, открыть новое: `/login` литовская. В том же окне нажать `EN` внизу галереи из п. 3 (адрес `http://localhost:8000/…`, не поддомен) и открыть `/login`: английская.

## Блокировка галереи по жалобе (DSA): ручная очистка превью и ZIP

Если по жалобе нужно немедленно убрать уже выданные ссылки на превью и ZIP (сама блокировка в админке ставит `451` на маршрутах галереи, помечает ZIP-части `deleted` и растит `epoch`, а загрузка новых фото и RAW в альбом запрещается, D-309 / D-416):

1. Узнать `id` альбома, `account_id` и (если нужно оборвать 6-часовые ZIP-ссылки) ключи объектов ZIP в базе:
   `docker compose -p ftdsk exec app php artisan tinker --execute="\$a = App\Models\Album::findOrFail('ALBUM_ID'); echo \$a->account_id, PHP_EOL; App\Models\ZipPart::where('album_id', \$a->id)->pluck('key')->each(fn (\$k) => print(\$k . PHP_EOL));"`
2. **Bunny Storage:** удалить каталог `p/<ALBUM_ID>/` (превью вариантов `thumb`, `view`, `web`).
3. **Bunny Pull Zone (кэш CDN):** выполнить Purge кэша по пути `/p/<ALBUM_ID>/*` (или Purge зоны целиком), чтобы ранее открытые URL превью перестали отдаваться с edge-узлов CDN.
4. **OVH Object Storage (ZIP):** при необходимости немедленно закрыть выданные 6-часовые ссылки — удалить выведенные в п. 1 объекты `z/<ACCOUNT_ID>/<ALBUM_ID>/…`.
5. **Оригиналы не трогать:** объекты `o/<ACCOUNT_ID>/<ALBUM_ID>/…` и `r/<ACCOUNT_ID>/<ALBUM_ID>/…` в OVH и вторая копия на Hetzner Storage Box (`/archive/o/<ACCOUNT_ID>/<ALBUM_ID>/…`) не удаляются (D-272): они нужны на случай апелляции или снятия блокировки. При снятии блокировки ZIP-части пересобираются (`ZipReconciler`), а превью **сами не пересоздаются**: если в п. 2 был удалён каталог `p/<ALBUM_ID>/`, после снятия блокировки превью этого альбома нужно строить заново отдельно (строки превью в базе остаются, `ftdsk:backfill-previews` их не пересоздаёт); без этого миниатюры будут битыми.
