# ftdsk

Nuotraukų galerijos fotografams. Privati saugykla.

Sprendimai ir planas: Google Drive, aplankas `ftdsk`.

## Vietinė aplinka

```
make up       # paleidžia programą http://localhost:8000
make invite ARGS="--slug=jonas"   # pakvietimas su fotografo adresu ftd.sk/jonas/…; nuorodą išspausdina
make test
make lint
```

`make up` taip pat paleidžia vietinę originalų saugyklą (S3 API, RustFS) adresu http://localhost:9000
ir tvarkaraštį su įkėlimų šlavėju. Naršyklės testas įkėlimui: `tests/browser/README.md`.

Taisyklės modeliui, kuris rašo kodą: `CLAUDE.md`.
