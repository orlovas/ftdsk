# ftdsk

Nuotraukų galerijos fotografams. Privati saugykla.

Sprendimai ir planas: Google Drive, aplankas `ftdsk`.

Serveryje du domenai: `ftdsk.com` – pradinis puslapis, prisijungimas, kabinetas, mokėjimai ir laiškai; `ftd.sk` – galerijos
(`<vardas>.ftd.sk`). Vietoje abu – `localhost`.

## Vietinė aplinka

```
make up       # paleidžia programą http://localhost:8000
make invite ARGS="--slug=jonas"   # pakvietimas su fotografo adresu jonas; nuorodą išspausdina
make test
make lint
```

`make up` taip pat paleidžia vietinę originalų saugyklą (S3 API, RustFS) adresu http://localhost:9000
ir tvarkaraštį su įkėlimų šlavėju. Naršyklės testas įkėlimui: `tests/browser/README.md`.

Duomenų bazės iškrovos patikra (D-147): `php artisan ftdsk:check-database-dump --identity=… --into=…` ten, kur yra
privatus age raktas ir antros saugyklos prieiga; be rakto argumento imama naujausia iškrova iš saugyklos. Patikros
bazę sukurk tuščią prieš tai ir ištrink po to.

Taisyklės modeliui, kuris rašo kodą: `CLAUDE.md`.
