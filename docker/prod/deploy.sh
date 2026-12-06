#!/bin/sh
# Išleidimas serveryje (/srv/ftdsk), paleidžia .github/workflows/deploy.yml per SSH vartotoju deploy.
#   sh deploy.sh <commit>    – paleisti atvežtą atvaizdą ftdsk-app:<commit>; nepavykus grąžinti ankstesnį
#   sh deploy.sh --rollback  – grąžinti ankstesnį išleidimą (be surinkimo)
#   sh deploy.sh --restart   – iš naujo paleisti dabartinį išleidimą (pakeitus .env)
# Kiekvienas išleidimas guli releases/<commit>/ (compose.prod.yaml ir šis failas). current ir previous – nuorodos į juos.
# Migracijos atgal neatsukamos: atkūrus ankstesnį kodą schema lieka nauja, todėl migracijos turi būti suderinamos atgal.
set -eu

cd /srv/ftdsk
test -f .env || { echo "Nėra /srv/ftdsk/.env (pavyzdys .env.production.example)."; exit 1; }
domain=$(sed -n 's/^SITE_DOMAIN=//p' .env)
# CI išleidimą tikrina su SITE_DOMAIN=localhost: sertifikatą tada išduoda vidinis Caddy CA, kuriuo curl nepasitiki.
insecure=
[ "$domain" != localhost ] || insecure=-k

compose() {
    tag=$1
    shift
    FTDSK_TAG=$tag docker compose --project-directory /srv/ftdsk -f "releases/$tag/compose.prod.yaml" "$@"
}

# Paleidžia išleidimą ir tikrina, ar svetainė atsako per HTTPS taip, kaip ją mato internetas (pirmas sertifikatas
# gali užtrukti, todėl kartojama iki minutės). Grandinė per &&:
# funkcija kviečiama „if !“ viduje, kur set -e neveikia, o nepavykusi migracija turi sustabdyti viską.
start() {
    compose "$1" up -d --wait postgres \
        && compose "$1" run --rm --no-deps app php artisan migrate --force \
        && compose "$1" up -d --wait --wait-timeout 300 --remove-orphans \
        && curl -fsS $insecure --max-time 10 --retry 12 --retry-delay 5 --retry-all-errors \
            --resolve "$domain:443:127.0.0.1" "https://$domain/up" -o /dev/null
}

release() { basename "$(readlink "$1" 2>/dev/null || echo none)"; }

current=$(release current)
previous=$(release previous)

if [ "${1:-}" = "--restart" ]; then
    test "$current" != none || { echo "Dar nėra nė vieno išleidimo."; exit 1; }
    compose "$current" up -d --force-recreate --wait --wait-timeout 300
    start "$current"
    echo "OK: $current paleistas iš naujo."
    exit 0
fi

if [ "${1:-}" = "--rollback" ]; then
    test "$previous" != none || { echo "Nėra ankstesnio išleidimo."; exit 1; }
    echo "Grąžinamas $previous (dabar $current)."
    start "$previous"
    ln -sfn "releases/$previous" current
    ln -sfn "releases/$current" previous
    echo "OK: veikia $previous."
    exit 0
fi

new=${1:?commit}
test -f "releases/$new/compose.prod.yaml" || { echo "Nėra releases/$new/compose.prod.yaml."; exit 1; }

if ! start "$new"; then
    echo "Išleidimas $new nepavyko."
    if [ "$current" != none ] && [ "$current" != "$new" ]; then
        echo "Grąžinamas $current."
        start "$current"
    fi
    exit 1
fi

if [ "$current" != "$new" ]; then
    [ "$current" = none ] || ln -sfn "releases/$current" previous
    ln -sfn "releases/$new" current
fi

# Užšifruota .env kopija antroje saugykloje (D-051), kai ENV_BACKUP_ENABLED=true. Nepavykus išleidimas lieka veikti,
# o GitHub Actions parodo įspėjimą.
if [ "$(sed -n 's/^ENV_BACKUP_ENABLED=//p' .env)" = true ]; then
    compose "$new" run --rm -T --no-deps app php artisan ftdsk:backup-env < .env \
        || echo "::warning::.env kopija neįrašyta (žr. išvestį aukščiau)."
fi

# Laikomi penki naujausi išleidimai ir jų atvaizdai; current ir previous niekada netrinami.
keep=$(ls -1t releases | head -n 5; release current; release previous)
for dir in $(ls -1 releases); do
    echo "$keep" | grep -qx "$dir" && continue
    # Atvaizdo gali nebūti (senas išleidimas) arba jį dar naudoja konteineris: tada jis paliekamas, išleidimas tęsiamas.
    docker image rm "ftdsk-app:$dir" "ftdsk-web:$dir" || echo "Atvaizdai $dir palikti."
    rm -rf "releases/$dir"
done

echo "OK: veikia $new (ankstesnis $(release previous))."
