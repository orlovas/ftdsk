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

Trys skyriai, visi privalomi: „Kas padaryta“, „Kas nepadaryta“, „Kas nepatikrinta ir kodėl“.
Kiekvienas teiginys apie veikimą patvirtinamas komanda ir jos išvestimi arba žingsniais žmogui.
Ko nepaleidai – taip ir rašyk: „nepaleidau“.

## Šis projektas

- Sąsajos tekstai – tik `lang/lt/*.php`, ne šablonuose. Modelio parašytas lietuviškas tekstas – juodraštis (Q-055).
- Spalvos, šriftai, tarpai – tik `public/css/ftdsk.css` kintamuosiuose (ADR-B10).
- Skaičiai, nuo kurių priklauso elgsena – `config/ftdsk.php`.
- Svetimų nuotraukų (ir Sergej vestuvių archyvo) saugykloje ir testuose nėra.
- Komandos: `make up`, `make test`, `make lint`, `make invite`.
