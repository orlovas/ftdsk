# ftdsk: taisyklės modeliui, kuris rašo kodą

Tiesos šaltinis – Google Drive aplankas `ftdsk`, ne šis failas (D-021).
Prieš darbą perskaityk ten, šia tvarka:

1. `docs/08-AI-CODING-RULES.md` – taisyklės prieš dubliavimą, lopus ir netikrą „padaryta“.
2. `briefs/B-02-pr-briefs-alpha-beta.md` – PR užduotys, duomenų modelis, adresai.
3. ADR failus, kuriuos nurodo užduotis.

Sprendimų statusą DECIDED deda tik Sergej. Modelis prideda tik PROPOSED eilutes naujame ADR faile.

## Invariantai (aukščiau už bet kurią užduotį)

1. Originalas niekada nekeičiamas: objekto SHA-256 saugykloje lygus tam, ką atsiuntė naršyklė.
2. Alfoje ir betoje programa nieko netrina iš saugyklų fiziškai – tik žymi `deleted_at` arba `trashed_at`.
3. `archived_at` dedamas tik tada, kai kopijos SHA-256 sutapo su duomenų baze.
4. Serveris nestovi duomenų kelyje: nei įkėlimas, nei originalų ir ZIP atsisiuntimas neina per programą.
5. Objektų raktai nekeičiami.
6. Saugyklos pasiekiamos tik per `OriginalStore`, `ArchiveStore`, `PreviewStore`.
7. Nuotraukos būsena keičiama vienoje kodo vietoje.
8. Būsenų žodžiai visur tie patys: Keliama, Apdorojama, Paruošta, Dvi kopijos.

## Ataskaita kiekviename PR

PR aprašas rašomas pagal `.github/pull_request_template.md`; užpildyk visus skyrius, tuščią – žodžiu „nieko“.
Trys skyriai privalomi (pavadinimai kaip šablone, rusiškai, kaip 08-AI-CODING-RULES 19 p.): „Что сделано“, „Что не сделано“, „Что не проверено и почему“.
Kiekvienas teiginys apie veikimą patvirtinamas komanda ir jos išvestimi arba žingsniais žmogui.
Ko nepaleidai – taip ir rašyk: „nepaleidau“.

## Peržiūra: kad Sergej neskaitytų viso kodo

- PR ne didesnis kaip ~300 eilučių be testų ir lock failų; didesnį skaldyk į du. CI parodo įspėjimą.
- `make test` ir `make lint` paleidžiami prieš prašant Sergej. Architektūros testai (`tests/Architecture`) mašina tikrina invariantus 2, 6, 7 ir 08 taisykles 14, 16, 28, 37, 38. Testo nekeisk, kad praeitų (15 taisyklė); jei manai, kad taisyklė pasenusi, sustok ir paklausk.
- Prieš rodant PR Sergej, paleisk subagentą `pr-reviewer` (`.claude/agents/pr-reviewer.md`) su PR šaka ir brifu. Ištaisyk radinius, o rezultatą įrašyk į aprašo skyrių „Проход свежего агента“.
- Atgaliniu būdu pakeičiamus dalykus (kodo struktūra, pavadinimai, smulkus UX) sprendi pats ir surašyk į „Решения, которые я принял сам“. Sergej klausk tik dėl pinigų, pažadų klientams, teisinių dalykų ir duomenų schemos. Klausimų iš brifo pabaigos nesprendi (41 taisyklė).
- „Проверить за 5 минут“ – konkretūs žingsniai su laukiamu rezultatu. Be jų PR nelaikomas paruoštu.

## Rizikos zonos (Sergej skaito tik jas)

PR apraše „Где смотреть код“ nurodyk tik čia patenkančius pakeistus failus ir eilutes.

- Autentifikacija ir įrenginiai: `app/Http/Middleware/*`, `app/Http/DeviceCookie.php`, `app/Http/CurrentDevice.php`, `app/Services/InviteActivator.php`, `app/Services/InviteIssuer.php`, `app/Support/SecretToken.php`, `app/Models/DeviceSession.php` (`open()`: naujas įrenginys ir jo žetonas), `app/Http/Controllers/LoginController.php`, `app/Services/LoginLinkActivator.php` ir `app/Models/LoginToken.php` (prisijungimas nuoroda iš laiško: vienkartinė, su terminu, įrenginių riba), `app/Services/LoginLinkIssuer.php` ir `app/Jobs/SendLoginLink.php` (laiškas tik esamam adresui, nuorodos adresas iš APP_URL, eilėje tik adresas), `app/Models/Invite.php` (`status()`: kada pakvietimas nebejungia įrenginių), `Account::normalizeEmail()` (pagal jį ieškoma paskyra prisijungiant).
- Prieiga prie albumų: `routes/web.php` (kurios maršrutų grupės kokį middleware turi), `EnsureAlbumOwner`, `app/Services/AlbumPublisher.php` (kada galerija tampa vieša), `app/Http/Controllers/AccountController.php` (el. paštas taps prisijungimo adresu; `updateProfile()`: fotografo duomenys, kuriuos mato svečiai), `app/Support/PublicLink.php` (kokias nuorodas galima įrašyti ir rodyti svečiui: tik http(s)). `app/Http/Controllers/GalleryController.php` (kas matomas be prisijungimo: tik paskelbta, ne šiukšlinėje, su režimu; be peržiūros teisės – nė vieno peržiūros adreso; originalo atsisiuntimas `download()` – tik su atsisiuntimo teise ir tik nuotraukai, kurią mato puslapis; slaptažodžio bandymų riba `unlock()`), `app/Services/GalleryAccess.php` ir `app/Enums/GuestAccess.php` (ką svečias gali kiekviename režime, slaptažodžio įsiminimas sesijoje), `app/Services/GalleryShare.php` (tekstas, kurį fotografas siunčia klientui: pagal režimą, be slaptažodžio; pats prieigos nekeičia), `app/Models/Album.php` (`visiblePhotos()`: kurias nuotraukas svečias mato; `published()`: kuriam albumui sudaromi ZIP; `settled()`: kada įkėlimas laikomas baigtu – nuo to priklauso skelbimas ir ZIP; `coverAmong()`: kuri rodoma viršeliu; `coversOf()`: viršeliai albumų sąraše; `holdsTwoCopies()`: kada fotografui rodoma „Dvi kopijos“, PROPOSED, Q-075), `app/Models/Photo.php` (`scopeAwaitingSecondCopy()`: kuri nuotrauka laukia antros kopijos – iš jos skaičiuojamas ir „Dvi kopijos“, ir perspėjimai), `app/Http/Controllers/AlbumCoverController.php` (fotografas renka viršelį: tik savo albumo ir tik iš matomų nuotraukų), `app/Http/Controllers/AlbumController.php` (`index()`: nuo `where('account_id')` priklauso, kieno albumai ir peržiūros parodomi kabinete), `app/Http/Controllers/AlbumAccessController.php` (fotografas keičia režimą ir slaptažodžius: tik savo albumo, slaptažodis – tik maiša, kitų režimų laukeliai neskaitomi), `app/Http/Controllers/LocalPreviewController.php` (vietinių peržiūrų kelias, tik su `PREVIEWS_DRIVER=folder`). Užklausų ribos (PR 7): `AppServiceProvider::boot()` ribotuvai `signed-links` (svečiui – pagal IP, IPv6 /64) ir `upload-links` (fotografui – pagal paskyrą), skaičiai `rate_limits` faile `config/ftdsk.php`, `throttle:` maršrutuose.
- Saugykla ir įkėlimas: `app/Storage/*`, `app/Services/UploadIntake.php`, `app/Http/Controllers/UploadController.php`.
- ZIP: `app/Zip/*` (kurios nuotraukos, kokiais vardais ir į kokias dalis patenka į svečio archyvą; `ZipPartTransitions` ir `ZipReconciler`: kada dalis nebeduodama ir kada statoma nauja – nuo to priklauso ir saugyklos užimtumas), `app/Jobs/BuildZipPart.php`, `app/Console/Commands/ReconcileZips.php`, jungtis `zip` faile `config/queue.php` ir compose paslauga `zip-worker` (kada, kiek kartų ir kiek dalių vienu metu sudaroma). `ZipPartTransitions::revoke()`, kviečiama iš `AlbumAccessController::update()`: išsaugotas slaptažodis atšaukia dalis (D-129). `app/Zip/ZipOffer.php`, `GalleryController::zip()` ir `zipPart()`: kurias dalis ir kam duodama atsisiųsti (tik su atsisiuntimo teise, tik „ready“, dabartinės epochos ir dabartinės sudėties; nuorodos galiojimas).
- Antroji kopija (D-110, D-167): `app/Jobs/ArchiveOriginal.php`, `app/Services/PhotoArchiver.php` (kada kopija laikoma patikrinta: originalo suma = duomenų bazės suma, tada ArchiveStore::put), `app/Services/ArchiveProblems.php` (kada nuotrauka nustoja būti bandoma ir kada sustoja visi bandymai), `app/Console/Commands/ArchiveOriginals.php` ir jos tvarkaraštis `routes/console.php` su `ARCHIVE_COPY_ENABLED` (kurios nuotraukos statomos kopijuoti ir ar apskritai kopijuojama), `app/Console/Commands/CheckSecondCopy.php` ir jos tvarkaraštis (kada siunčiamas perspėjimas: tik su `ARCHIVE_COPY_ENABLED`, be `--album` ir `--dry-run`), `PhotoTransitions::markArchived()` (vienintelė vieta, kur rašomas `archived_at`), jungtis `archive` faile `config/queue.php`, `archive.copy` ir `archive.connections` faile `config/ftdsk.php`, `app/Alerts/*`, `alerts` faile `config/ftdsk.php` ir `AppServiceProvider` (`AlertChannel` susiejimas, `telegramChannel()`: vietoje Telegram neleidžiamas) (kur ir ar apskritai siunčiami perspėjimai: Telegram žetonas tik iš env, vietoje Telegram neleidžiamas, žinutėse nėra fotografų duomenų; `SecondCopyMonitor`: kada perspėjama – 2 val. be kopijos, sumų neatitikimas, vienas perspėjimas per epizodą, nieko be `ARCHIVE_COPY_ENABLED`) ir compose paslauga `archive-worker` (kiek kopijų vyksta vienu metu ir kiek ryšių laiko Storage Box: riba 10, D-153).
- Originalo atkūrimas: `app/Services/OriginalRestorer.php` ir `app/Console/Commands/RestoreOriginal.php` (vienintelė vieta, iš kurios programa rašo į „o/“ raktą: tik kai objekto nėra, tik patikrintą kopiją; `OriginalStore::restore()`).
- Duomenų bazės iškrova (D-147): `app/Services/DatabaseDump.php` (ką ir kuo šifruojant siunčiame į antrą saugyklą; slaptažodis tik aplinkoje), `app/Console/Commands/CheckDatabaseDump.php` (atkuria tik į tuščią, ne programos bazę), `app/Console/Commands/DumpDatabase.php` ir jos tvarkaraštis `routes/console.php` su `DATABASE_DUMP_ENABLED`. Serverio .env kopija (D-051): `DatabaseDump::backupEnvironment()` ir `app/Console/Commands/BackupEnv.php` (turinys tik į age stdin, saugykloje tik užšifruotas), paleidimas `docker/prod/deploy.sh` su `ENV_BACKUP_ENABLED`.
- Administravimas (ADR-B17): `app/Models/Admin.php` (kurie laukai niekada neišvedami; el. pašto paieška), `app/Enums/AdminRole.php` (vaidmenų reikšmės; teisės pagal vaidmenį ateis su W2), `app/Services/AdminTotp.php` (antras veiksnys: tik per biblioteką; `consume()` – kodas priimamas vieną kartą, tik dabartinis ar ankstesnis žingsnis), `app/Console/Commands/AdminCreate.php`, `AdminDisable.php`, `AdminResetTotp.php` ir `PrintsTotpSecret.php` (vienintelis būdas sukurti administratorių; slaptažodis tik maiša, TOTP paslaptis šifruota ir parodoma vieną kartą), `admin` faile `config/ftdsk.php`. Prisijungimas (A1): `app/Http/Controllers/AdminLoginController.php` (viena klaida bet kokiam atsisakymui, bandymų ribos; TOTP kodas tikrinamas ir sunaudojamas tik po teisingo slaptažodžio ir tik neišjungtam administratoriui), `app/Http/Middleware/AuthenticateAdmin.php` (kas įleidžiamas, sesijos ribos, išjungtas administratorius išmetamas), guard `admin` faile `config/auth.php` (niekada ne numatytasis), `routes/admin.php` ir `/admin` grupė `routes/web.php` (tik su `ADMIN_ENABLED`, prieš galerijos maršrutus; rašymo maršrutai – tik prisijungimas ir atsijungimas). Žurnalas ir perspėjimai (W1, D-205, D-206): `app/Services/ActionLog.php` (vienintelė vieta, kuri rašo į `action_log`; tik prirašo; `meta` – tik id ir parametrai, be el. pašto, slaptažodžių, žetonų, maišų, kodų, vardų ir pavadinimų), `app/Models/ActionLogEntry.php` (eilutės nekeičiamos ir netrinamos), `app/Enums/LoggedAction.php` ir `app/Enums/ActorType.php` (reikšmės saugomos bazėje), `app/Alerts/AdminLoginAlerts.php` ir `alerts.admin_login` faile `config/ftdsk.php` (žinutė apie kiekvieną prisijungimą ir apie nesėkmių seriją, tik id ir skaičiai; neišsiųsta žinutė prisijungimo nestabdo). Išorinis heartbeat ir serverio paleidimas (Q-076, PR 7): `app/Alerts/Heartbeat.php`, `heartbeat` faile `config/ftdsk.php` ir pingai `routes/console.php` (kurios komandos sėkmė pranešama healthchecks.io; adresas slaptas, į žurnalą nepatenka), `app/Console/Commands/ServerStarted.php` (viena žinutė vienam serverio paleidimui).
- Būsenos ir trynimas: `app/Services/PhotoTransitions.php`, `app/Console/Commands/SweepUploads.php`.
- Pinigai ir limitai: `app/Services/Quota.php`, `app/Enums/Plan.php`, `config/ftdsk.php`.
- Duomenų schema: `database/migrations/*`, jų paleidimas serveryje `docker/prod/deploy.sh` (iškrova prieš migracijas, atsukimas grąžina tik kodą).
- Išleidimas (PR 7): `.github/workflows/deploy.yml` (tik main, tik su žaliu CI, paslaptys aplinkoje production).
- Serverio atvaizdas (PR 7): `Dockerfile` tikslas `prod` (kas patenka į atvaizdą, USER www-data, opcache), `docker/prod/*`, `.dockerignore` (paslaptys ir testai į atvaizdą nepatenka). `compose.prod.yaml` (prievadus į išorę skelbia tik caddy; darbuotojų skaičius ir ribos) ir `docker/prod/Caddyfile` (`php_fastcgi` duoda tikrą kliento IP ribotuvams ir action_log; X-Forwarded-For nepasitikima; tik A įrašas DNS – be AAAA, kol Docker tinklas be IPv6).
- Patikrų silpninimas: `.github/workflows/*`, `phpstan.neon`, `phpunit.xml`, `tests/Architecture/*`.
- Adresai (po pirmos nuorodos klientui nekeičiami): `app/Rules/PhotographerSlug.php`, `app/Services/AlbumCreator.php`, `app/Services/InviteIssuer.php` ir `app/Console/Commands/CreateInvite.php` (`--slug`), `app/Console/Commands/SmokeCheck.php` (dūmų patikra serveryje: kuria paskyras smoke-…, pabaigoje albumą uždaro, nieko netrina), `app/Enums/AccessMode.php`, `Album::access_mode`.

Naujas failas, kuris patenka į vieną iš šių sričių, rašomas į šį sąrašą tame pačiame PR.

## Šis projektas

- Sąsajos tekstai – tik `lang/lt/*.php`, ne šablonuose. Modelio parašytas lietuviškas tekstas – juodraštis (Q-055).
- Spalvos, šriftai, tarpai – tik `public/css/ftdsk.css` kintamuosiuose (ADR-B10).
- Skaičiai, nuo kurių priklauso elgsena – `config/ftdsk.php`.
- Svetimų nuotraukų (ir Sergej vestuvių archyvo) saugykloje ir testuose nėra.
- Komandos: `make up`, `make test`, `make lint`, `make invite`.
