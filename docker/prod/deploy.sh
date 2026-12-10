#!/bin/sh
# Išleidimas serveryje (/srv/ftdsk), paleidžia .github/workflows/deploy.yml per SSH vartotoju deploy.
#   sh deploy.sh <commit>    – paleisti atvežtą atvaizdą ftdsk-app:<commit>; nepavykus grąžinti ankstesnį
#   sh deploy.sh --rollback  – grąžinti ankstesnį išleidimą (be surinkimo)
#   sh deploy.sh --restart   – iš naujo paleisti dabartinį išleidimą (pakeitus .env)
# Kiekvienas išleidimas guli releases/<commit>/ (compose.prod.yaml ir šis failas). current ir previous – nuorodos į juos.
# Migracijos atgal neatsukamos: atkūrus ankstesnį kodą schema lieka nauja, todėl migracijos turi būti suderinamos atgal.
set -eu

cd /srv/ftdsk
# Vienas scenarijus vienu metu (mygtukas ir rankinis --restart per SSH).
exec 9> /srv/ftdsk/.deploy.lock
flock -n 9 || { echo "Kitas išleidimas dar vyksta."; exit 1; }
test -f .env || { echo "Nėra /srv/ftdsk/.env (pavyzdys .env.production.example)."; exit 1; }
setting() { sed -n "s/^$1=//p" .env | tr -d '\r"'; }
domain=$(setting SITE_DOMAIN)
# CI išleidimą tikrina su SITE_DOMAIN=localhost: sertifikatą tada išduoda vidinis Caddy CA, kuriuo curl nepasitiki.
insecure=
[ "$domain" != localhost ] || insecure=-k

compose() {
    tag=$1
    shift
    FTDSK_TAG=$tag docker compose --project-directory /srv/ftdsk -f "releases/$tag/compose.prod.yaml" "$@"
}

# Ar https://$1$2 per šį serverį atsako kodu $3. Sertifikatas tikrinamas (išskyrus localhost, žr. insecure);
# pirmas sertifikatas gali užtrukti, todėl kartojama (~1 min, o kai nėra ryšio – iki ~3 min.).
answers() {
    code=$(curl -sS $insecure --max-time 10 --retry 12 --retry-delay 5 --retry-all-errors \
        --resolve "$1:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$1$2") && [ "$code" = "$3" ] && return 0
    echo "https://$1$2: atsakymas ${code:-nėra}, laukta $3."
    return 1
}

# Visi trys adresų tipai (D-378): pagrindinis, www (nukreipimas) ir bet kuris fotografo subdomenas. Subdomeno „/“
# programa atsako 404 (Subdomains::guard), todėl tikrinamas sertifikatas ir kelias iki PHP, o ne konkreti galerija.
healthy() {
    answers "$domain" /up 200 && answers "www.$domain" /up 301 || return 1
    case $(setting TLS_MODE) in
        '' | off) echo "Subdomenas netikrinamas (TLS_MODE=off)." ;;
        *) answers "deploy-check.$domain" / 404 ;;
    esac
}

# Paleidžia išleidimą ir tikrina, ar svetainė atsako per HTTPS taip, kaip ją mato internetas. Prieš migracijas – duomenų bazės iškrova, jei ji įjungta: atsukus
# kodą schema lieka nauja, o iškrova leidžia grįžti ir su duomenimis. Grandinė per &&: funkcija kviečiama „if !“
# viduje, kur set -e neveikia, o nepavykusi iškrova ar migracija turi sustabdyti viską.
start() {
    compose "$1" up -d --wait postgres \
        && { [ "$(setting DATABASE_DUMP_ENABLED)" != true ] || compose "$1" run --rm --no-deps app php artisan ftdsk:dump-database; } \
        && compose "$1" run --rm --no-deps app php artisan migrate --force \
        && compose "$1" up -d --wait --wait-timeout 300 --remove-orphans \
        && healthy
}

# Užšifruota .env kopija antroje saugykloje (D-051), kai ENV_BACKUP_ENABLED=true: po išleidimo ir po --restart (.env
# pakeitimo). Nepavykus išleidimas lieka veikti, o GitHub Actions ir terminalas parodo įspėjimą.
backup_env() {
    [ "$(setting ENV_BACKUP_ENABLED)" = true ] || return 0
    compose "$1" run --rm -T --no-deps app php artisan ftdsk:backup-env < .env \
        || echo "::warning::.env kopija neįrašyta (žr. išvestį aukščiau)."
}

release() { basename "$(readlink "$1" 2>/dev/null || echo none)"; }

current=$(release current)
previous=$(release previous)

if [ "${1:-}" = "--restart" ]; then
    test "$current" != none || { echo "Dar nėra nė vieno išleidimo: paleisk išleidimą mygtuku."; exit 1; }
    if ! { compose "$current" up -d --force-recreate --wait --wait-timeout 300 && start "$current"; }; then
        echo "::error::$current po .env pakeitimo nepakilo. Patikrink .env ir: docker compose -p ftdsk ps"
        exit 1
    fi
    backup_env "$current"
    echo "OK: $current paleistas iš naujo."
    exit 0
fi

if [ "${1:-}" = "--rollback" ]; then
    test "$previous" != none || { echo "Nėra ankstesnio išleidimo."; exit 1; }
    echo "Grąžinamas $previous (dabar $current)."
    if ! start "$previous"; then
        echo "::error::Grąžinti $previous nepavyko; nuorodos nepakeistos (current – $current). Svetainė gali neveikti: rašyk Claude."
        exit 1
    fi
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
        start "$current" || echo "::error::Grąžinti $current irgi nepavyko. Svetainė gali neveikti: rašyk Claude."
    fi
    exit 1
fi

if [ "$current" != "$new" ]; then
    [ "$current" = none ] || ln -sfn "releases/$current" previous
    ln -sfn "releases/$new" current
fi

backup_env "$new"

# Laikomi penki naujausi išleidimai ir jų atvaizdai; current ir previous niekada netrinami.
keep=$(ls -1t releases | head -n 5; release current; release previous)
for dir in $(ls -1 releases); do
    echo "$keep" | grep -qx "$dir" && continue
    # Atvaizdo gali nebūti (senas išleidimas) arba jį dar naudoja konteineris: tada jis paliekamas, išleidimas tęsiamas.
    docker image rm "ftdsk-app:$dir" "ftdsk-web:$dir" || echo "Atvaizdai $dir palikti."
    rm -rf "releases/$dir"
done

echo "OK: veikia $new (ankstesnis $(release previous))."
