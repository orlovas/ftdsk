# ftdsk: taisyklės modeliui, kuris rašo kodą

Tiesos šaltinis – Google Drive aplankas `ftdsk`, ne šis failas (D-021).
Prieš darbą perskaityk ten, šia tvarka:

1. `docs/08-AI-CODING-RULES.md` – taisyklės prieš dubliavimą, lopus ir netikrą „padaryta“.
2. `briefs/B-02-pr-briefs-alpha-beta.md` – PR užduotys, duomenų modelis, adresai.
3. ADR failus, kuriuos nurodo užduotis.

Sprendimų statusą DECIDED deda tik Sergej. Modelis prideda tik PROPOSED eilutes naujame ADR faile.

## Invariantai (aukščiau už bet kurią užduotį)

1. Originalas niekada nekeičiamas: objekto SHA-256 saugykloje lygus tam, ką atsiuntė naršyklė.
2. Programa nieko netrina iš saugyklų fiziškai – tik žymi `deleted_at` arba `trashed_at`. Trys išimtys, visas vykdo `TrashPurger`: tai, kas šiukšlinėje išbuvo 14 dienų (D-358, D-364); RAW failai, praėjus 90 dienų po ftdsk+ pabaigos (`accounts.raw_erase_after`, D-354); eksporto duomenų failas (JSON, „e/“), pasibaigus jo nuorodoms (`account_exports.expires_at`, D-502).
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
- Atgaliniu būdu pakeičiamus dalykus (kodo struktūra, pavadinimai, smulkus UX) sprendi pats ir surašyk į „Решения, которые я принял сам“. Sergej klausk tik dėl pinigų, pažadų klientams, teisinių dalykų, duomenų schemos ir to, kas išvardyta žemiau „Visada klausiame Sergej“. Klausimų iš brifo pabaigos nesprendi (41 taisyklė).
- „Проверить за 5 минут“ – konkretūs žingsniai su laukiamu rezultatu. Be jų PR nelaikomas paruoštu.

## Rizikos zonos

Dvi zonos (D-332). Kodo skaito tik Sergej ir tik raudonos zonos failus; likusį kodą saugo testai ir `pr-reviewer`.
Kodėl failas čia – viena eilutė; kaip jis veikia – failo viršuje esančiame docblock, ne čia.

### Raudona zona (ne daugiau 21 failas)

Sąrašą keičia tik Sergej. Jei manai, kad naujas failas turėtų būti raudonas, parašyk klausimą PR apraše; sąrašo pats nekeisk.
Mašina tikrina, kad failų ne daugiau kaip 21 ir kad jie egzistuoja (`tests/Architecture/RiskZonesTest.php`).

- `routes/web.php` – kurios maršrutų grupės kokį middleware turi, t. y. kas pasiekiama be prisijungimo.
- `app/Http/DeviceCookie.php` – įrenginio slapuko vardas, požymiai ir galiojimas; iš jo žetono randamas įrenginys.
- `app/Http/Middleware/EnsureAlbumOwner.php` – fotografas mato tik savo albumus.
- `app/Services/LoginLinkActivator.php` – nuoroda iš laiško tampa įrenginiu: vienkartinė, su terminu, įrenginių riba.
- `app/Models/DeviceSession.php` – naujo įrenginio žetonas (`open()`).
- `app/Http/Controllers/GalleryController.php` – kas matoma ir atsisiunčiama be prisijungimo.
- `app/Services/GalleryAccess.php` – ką svečias gali kiekviename galerijos režime.
- `app/Services/PhotoTransitions.php` – vienintelė vieta, kuri keičia nuotraukos būseną, `deleted_at` ir `archived_at` (invariantai 2, 3, 7).
- `app/Services/UploadIntake.php` – kas priimama įkelti ir ar telpa į limitą.
- `app/Services/RawTransitions.php` – vienintelė vieta, kuri keičia RAW failo būseną ir `deleted_at` (Q-106).
- `app/Services/PhotoArchiver.php` – kada antra kopija laikoma patikrinta (3 invariantas).
- `app/Services/OriginalRestorer.php` – vienintelė vieta, kuri programoje rašo į originalo raktą (1 ir 5 invariantai).
- `app/Services/Quota.php` – kiek paskyra gali laikyti (pinigai).
- `app/Support/Limits.php` – vienintelė vieta, kuri sprendžia paskyros limitus ir plano galiojimą (pinigai, D-326…D-328).
- `app/Http/Middleware/AuthorizeAdminAction.php` – administratoriaus rašymo veiksmų vartai: vaidmuo ir šviežias kodas.
- `app/Support/StripeSignature.php` – Stripe vebhuko parašo patikra: be jos kas nors galėtų pasiųsti „sumokėta“ (D-487).
- `app/Http/Controllers/StripeWebhookController.php` – Stripe vebhuko įėjimas: kas ir kaip pasirašytas gali pranešti „sumokėta“ (D-487).
- `app/Services/InvoiceIssuer.php` – kaip išduodama mūsų sąskaita faktūra: numeris, sumos, pirkėjo kopija; viena Stripe sąskaita – vienas dokumentas (D-487).
- `app/Services/ActionLog.php` – vienintelė vieta, kuri rašo į nekeičiamą veiksmų žurnalą.
- `app/Services/TrashPurger.php` – vienintelė vieta, kuri fiziškai trina iš saugyklų: negrįžtama (2 invarianto išimtis).
- `app/Models/Account.php` – keičiant tarifą uždeda arba nuima RAW ištrynimo datą (`raw_erase_after`, D-354).

### Geltona zona (testai ir `pr-reviewer`, Sergej kodo neskaito)

Kataloguose: `app/Http` (kiti failai, įskaitant visus middleware ir valdiklius), `app/Providers`, `app/Services`, `app/Models`, `app/Storage`, `app/Zip`, `app/Jobs`,
`app/Console`, `app/Alerts`, `app/Admin`, `app/Media`, `app/Support`, `app/Enums`, `app/Rules`, `app/Mail`, `routes/` (išskyrus `routes/web.php`), `config/`.
Naujas failas šiuose kataloguose gauna testą ir patenka į zoną automatiškai; sąrašo pildyti nereikia.

### Visada klausiame Sergej (nepriklausomai nuo zonos)

- Bet kuri nauja migracija ir duomenų schema (`database/migrations/*`, `docker/prod/deploy.sh`).
- Išleidimas ir serveris: `.github/workflows/*`, `Dockerfile`, `.dockerignore`, `docker/prod/*`, `compose.prod.yaml`.
- Patikrų silpninimas: `phpstan.neon`, `phpunit.xml`, esami `tests/Architecture/*` testai ir administravimo maršrutų sargas (`tests/Feature/Admin/AdminActionRoutesTest.php`, `ChecksAdminActionRoutes.php`); keisti esamo testo, kad praeitų, negalima (15 taisyklė). Naujas architektūros testas – leidžiama.
- Pinigai, pažadai klientams, teisiniai tekstai (`/salygos`, privatumas).

PR apraše „Где смотреть код“: raudonos zonos failai su eilutėmis ir tuo, į ką žiūrėti; geltonos zonos pakeisti failai – vienu sąrašu be eilučių.

## Šis projektas

- Sąsajos tekstai – tik `lang/lt/*.php`, ne šablonuose. Modelio parašytas lietuviškas tekstas – juodraštis (Q-055).
- Spalvos, šriftai, tarpai – tik `public/css/ftdsk.css` kintamuosiuose (ADR-B10).
- Skaičiai, nuo kurių priklauso elgsena – `config/ftdsk.php`.
- Svetimų nuotraukų (ir Sergej vestuvių archyvo) saugykloje ir testuose nėra.
- Komandos: `make up`, `make test`, `make lint`, `make invite`.
