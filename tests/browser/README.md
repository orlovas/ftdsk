# Naršyklės testas: įkėlimas ir apdorojimas

Tikrina tikroje naršyklėje prieš vietinę aplinką:

- B-02 PR 2 priėmimo punktus: aplankas nutempiamas ant lango, failai keliauja į S3 konteinerį, rezultatas tikrinamas ekrane ir bazėje;
- B-02 PR 3 punktus: 453 nuotraukos apdorojamos (du variantai, sha256, crc32, matmenys, vidutinė spalva), sumos lygios vietinių failų sumoms, objektai saugykloje po apdorojimo tie patys, sugadintas failas po trijų bandymų tampa „failed“, nepažįstamas – „rejected“. Išvestyje spausdinamas faktinis laikas ir mašina.

Failai sugeneruoti (spalvoti gradientai su triukšmu: JPEG 6000 × 4000 apie 5 MB, PNG, 16 bitų TIFF, HEIC, nukirstas JPEG, atsitiktiniai baitai).
Tikrų nuotraukų čia nėra ir būti negali.

```
make up
docker compose exec -T app php tests/browser/make-photos.php
cd tests/browser
npm ci
INVITE_URL=$(docker compose exec -T app php artisan ftdsk:invite) node upload.mjs
```

Reikia Node 20+ ir Chrome (`CHROME=/kelias/iki/chrome`, numatyta `/usr/bin/google-chrome`).
`FILES` keičia aplanko dydį (numatyta 453), `PHOTOS` – aplanką su sugeneruotais failais (numatyta `tests/browser/photos`).
Apdorojimo laikas priklauso nuo mašinos: darbuotojų du, po vieną libvips giją (D-028).

GitHub Actions šį testą paleidžia darbe „stack“.

## RAW

`raw.mjs` (paleidžia `upload.mjs` pabaigoje): RAW įkėlimas, 412 su tuo pačiu ir kitu turiniu, atsisiuntimas į aplanką su nutrūkimu.

## Tinklelio išdėstymas

`grid.mjs` tikrina tikrą `public/css/ftdsk.css`: galerijos ir viršelio pasirinkimo eilės užpildo plotį, kadrai neapkarpyti, paskutinė eilė netempiama.
Programos ir konteinerių nereikia, užtenka Node ir Chrome (`CHROME`, kaip aukščiau). GitHub Actions jį paleidžia darbe „checks“.

```
cd tests/browser && npm ci && node grid.mjs
```

## Skaidrių peržiūra

`slideshow.mjs` tikrina tikrą `public/js/slideshow.js` naršyklėje (Wake Lock gyvavimo ciklas ir 1 kadro atvejis, `Space` ant mygtukų ir `Alt`/`Meta`+rodyklės, `inert` + `Tab` ciklas ir fokusas po `exitFullscreen()`, istorijos žetonas ir „Atgal“ po perkrovimo / „Pirmyn“ / greito uždarymo-atidarymo). Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node slideshow.mjs`).

## Širdelės ir el. paštas

`favorites.mjs` tikrina tikrą `public/js/favorites.js` ir `public/css/ftdsk.css` naršyklėje su CSP antrašte (`action` ir `entry` režimai, fokusas po `Esc`, `Tab` riba modale, `invalid_email`, adreso keitimas, `419`, `429` su `Retry-After`, `404`, `guests_full`, `favorites_unavailable`, 44 px paspaudimo tikslas 390 px ekrane). Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node favorites.mjs`).

## El. paštas prieš atsisiuntimą

`download-email.mjs` tikrina tikrus `favorites.js`, `photo.js` ir `raw-download.js` naršyklėje su CSP antrašte (flash `guest_email_required` su saugia kelio patikra, `guests_full`, `403 download_email_required` su pakartojimu originalui ir RAW). Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node download-email.mjs`).

`download-pin.mjs` tikrina atsisiuntimo PIN langą (`pin.js` kartu su `favorites.js` ir `photo.js`): neteisingas PIN, limitas, originalas telefone per sistemos meniu, atšaukimas, PIN kartu su el. paštu, Esc ir fokusas, be JavaScript. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node download-pin.mjs`).

`email-note.mjs` tikrina, kad paaiškinimo po el. pašto lauku nuoroda, PIN langui ją paslėpus kartu su lauku, neužstrigdytų Tab rato (`trapTab` faile `favorites.js`). Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node email-note.mjs`).

## Vienos nuotraukos peržiūra

`photo.mjs` tikrina tikrus `ftdsk.css`, `favorites.js`, `photo.js`, `download-sheet.js`, `viewer.js` ir `gestures.js` naršyklėje su CSP antrašte: tris išdėstymus, atsisiuntimų lapą, listavimą be perkrovimo (klavišai, nuorodos, braukimas), bakstelėjimus, du pirštus ir braukimą žemyn. Puslapis sintetinis – pakeitus `gallery/photo.blade.php`, jį reikia atnaujinti ir čia. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node photo.mjs`); `SHOTS=aplankas` įrašo ekrano nuotraukas.

`photo-marks.mjs` tikrina dvigubą bakstelėjimą be el. pašto, pilname sąraše ir kai žymėti galima: didelė širdelė rodoma tik uždėjus žymą. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node photo-marks.mjs`).

## Šviesi ir tamsi tema

`theme.mjs` tikrina tikrus `theme.js`, `ftdsk.css` ir `landing.css` naršyklėje su CSP antrašte: perjungimą, pasirinkimo atmintį, įrenginio nustatymą, „Atgal“, šiukšles ir išimtis `localStorage`, puslapį be JavaScript, perjungiklio matmenis telefone ir ar tai, kas guli ant juodo arba ant nuotraukos, abiejose temose vienodos spalvos. Perjungiklio žymėjimas atkartoja `partials/theme.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node theme.mjs`).

## Galerijos antraštė ir „Bendrinti“

`gallery-share.mjs` tikrina tikrus `gallery-share.js` ir `ftdsk.css` naršyklėje su CSP antrašte: telefono meniu, atšaukimą, kopijavimą, uždraustą iškarpinę, puslapį be JavaScript ir mygtukų išdėstymą nuo 320 iki 1440 px. Žymėjimas atkartoja antraštę iš `gallery/show.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node gallery-share.mjs`).

## Viršelis telefone

`cover-phone.mjs` tikrina `ftdsk.css` viršelio taisykles: telefone stačiai (nuo 320 × 568) viršelis užima pirmą ekraną, o pavadinimas matomas su atrankos juosta ir be jos; kompiuteryje, planšetėje ir gulsčiame telefone vaizdas lyginamas pikselis į pikselį su viršeliu be užrašo. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node cover-phone.mjs`).

## Viršelio kadras

`cover.mjs` tikrina tikrus `cover.js` ir `ftdsk.css` naršyklėje su CSP antrašte: redaktorių (tempimas, rodyklės, mastelis, kita nuotrauka telefonui, „Atstatyti“, išsaugojimas ir tas pats vaizdas perkrovus, telefono skirtukai) ir svečio viršelį su išsaugotu kadru (telefonas siunčia tik savo nuotrauką). Serveris netikras, žymėjimas atkartoja `app/_cover-editor.blade.php` ir `gallery/show.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node cover.mjs`); `SHOTS=aplankas` įrašo ekrano nuotraukas.

## Albumo ekranas kabinete

`album.mjs` tikrina tikrus `album.js`, `album.css` ir `ftdsk.css` naršyklėje su CSP antrašte: plytelių dydį, failų vardus ir suskleistą koloną (įsiminimas iki pirmo piešimo, neveikianti saugykla), kopijavimą ir uždraustą iškarpinę, puslapį be JavaScript ir pasirinktą skirtuką telefone; su `album-select.js` – žymėjimą pele ir klaviatūra, trynimą su „Atkurti“, serverio klaidas ir 800 plytelių (serveris netikras). Žymėjimas atkartoja `app/photos.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node album.mjs`).

## Iškylantys langai ir meniu

`popover.mjs` tikrina tikrus `popover.js` ir `ftdsk.css` naršyklėje su CSP antrašte 390 ir 1440 px: atidarymą, Esc ir paspaudimą šalia, fokuso grąžinimą, meniu klaviatūrą ir vidinį meniu, lango kraštus, lapą iš apačios, puslapį be JavaScript. Žymėjimas atkartoja `components/pop.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node popover.mjs`).

## Kabineto meniu ir albumų sąrašas telefone

`menu.mjs` tikrina tikrus `menu.js`, `popover.js`, `album-picker.js`, `theme.js` ir `ftdsk.css` naršyklėje su CSP antrašte: viršutinės eilutės paskyros meniu ir albumo pasirinkimą, puslapį be JavaScript, lentelę kompiuteryje ir korteles 320–999 px ekrane. Žymėjimas atkartoja `app/_nav.blade.php` ir `app/albums.blade.php`. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node menu.mjs`).

## Pažymėtų ir skyriaus atsisiuntimas telefone

`selection.mjs` tikrina tikrus `selection.js`, `pin.js`, `favorites.js` ir `ftdsk.css` naršyklėje su CSP antrašte: dalis po 20 ir 200 MB ribą (Android Chrome – 10 ir 50 MB), meniu atšaukimą (`AbortError`), `429 Retry-After`, PIN ir el. pašto langų pratęsimą, HEIC praleidimą, web nukreipimą, dalies kartojimą po klaidos, užklausų nutraukimą uždarius langą, atsisiuntimą po „Pateikti“, tempą (failas per sekundę) ir pasenusį puslapį. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node selection.mjs`).

`selection-zip.mjs` tikrina tikrus `selection-zip.js`, `vendor/client-zip.js`, `selection.js`, `pin.js`, `favorites.js` ir `ftdsk.css` naršyklėje su CSP antrašte: srautą per `showSaveFilePicker` (nesuspaustą ZIP, dublikatų pervardijimą, atšaukimą), atsarginį dalijimą po ~500 MB su dalies kartojimu, `429 Retry-After`, PIN ir el. pašto pratęsimą bei užklausos nutraukimą uždarius langą. Paleidžiama kartu su `grid.mjs` arba atskirai (`CHROME=/kelias/iki/chrome node selection-zip.mjs`); `SHOTS=aplankas` įrašo ekrano nuotraukas.
