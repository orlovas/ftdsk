# Naršyklės testas: įkėlimas

Tikrina B-02 PR 2 priėmimo punktus tikroje naršyklėje prieš vietinę aplinką:
aplankas nutempiamas ant lango, failai keliauja į S3 konteinerį, rezultatas tikrinamas ekrane ir bazėje.

Failai generuojami (atsitiktiniai baitai su plėtiniu `.jpg`). Tikrų nuotraukų čia nėra ir būti negali.

```
make up
cd tests/browser
npm ci
INVITE_URL=$(docker compose exec -T app php artisan ftdsk:invite) node upload.mjs
```

Reikia Node 20+ ir Chrome (`CHROME=/kelias/iki/chrome`, numatyta `/usr/bin/google-chrome`).
`FILES` ir `FILE_MB` keičia aplanko dydį (numatyta 453 failai po 5 MB – apie 2,25 GB).

GitHub Actions šį testą paleidžia darbe „stack“.
