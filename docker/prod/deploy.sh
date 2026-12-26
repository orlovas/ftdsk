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
setting() { sed -n "s/^$1=//p" "${2:-.env}" | tr -d '\r"'; }
domain=$(setting SITE_DOMAIN)
root=$(setting FTDSK_ROOT_DOMAIN)
# CI išleidimą tikrina su SITE_DOMAIN=localhost: sertifikatą tada išduoda vidinis Caddy CA, kuriuo curl nepasitiki.
insecure=
[ "$domain" != localhost ] || insecure=-k

compose() {
    tag=$1
    shift
    if [ -f db-owner.env ]; then
        set -- --env-file .env --env-file db-owner.env -f "releases/$tag/compose.prod.yaml" "$@"
    else
        set -- -f "releases/$tag/compose.prod.yaml" "$@"
    fi
    FTDSK_TAG=$tag docker compose --project-directory /srv/ftdsk "$@"
}

random_secret() { head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n'; }

# Programa jungiasi duomenų bazės role be schemos teisių (docs/server-database.md). Savininko vardas ir slaptažodis –
# db-owner.env (jį gauna tik postgres ir vienkartinė paslauga „migrate“), o .env – programos rolės. Senas išleidimas
# (rollback) šios paslaugos neturi. Nepavykęs „config“ sustabdo viską: tai ne tas pats, kas senas išleidimas.
detect_roles() {
    services=$(compose "$1" --profile tools config --services) || return 1
    separate=false
    ! echo "$services" | grep -qx migrate || separate=true
}

# Prieš pirmą „up postgres“: naujame tome savininkas sukuriamas iš šio failo. Pirmą kartą į jį perkeliami .env duomenys.
owner_file() {
    [ ! -f db-owner.env ] && [ "$separate" = true ] || return 0
    owner=$(setting DB_USERNAME)
    password=$(setting DB_PASSWORD)
    # .env jau su programos role (naujas serveris iš kopijos arba db-owner.env dingo): savininkui – naujas slaptažodis.
    case $owner in
        *_app) owner=${owner%_app} password=$(random_secret) ;;
    esac
    [ -n "$owner" ] && [ -n "$password" ] || { echo "Tuščias DB_USERNAME arba DB_PASSWORD .env faile."; return 1; }
    (umask 077 && printf 'DB_OWNER_USERNAME=%s\nDB_OWNER_PASSWORD=%s\n' "$owner" "$password" > db-owner.env.new) \
        && mv db-owner.env.new db-owner.env
}

# Sugeneruotas savininko slaptažodis (48 šešioliktainiai) įrašomas ir į bazę: jau sukurtame tome POSTGRES_PASSWORD
# nieko nekeičia. Konteinerio viduje vietinis prisijungimas slaptažodžio neprašo; sakinys paduodamas per stdin.
owner_password() {
    [ "$separate" = true ] || return 0
    owner=$(setting DB_OWNER_USERNAME db-owner.env)
    password=$(setting DB_OWNER_PASSWORD db-owner.env)
    # Kitoks – paties įrašytas pirminis .env slaptažodis: bazėje jis jau yra.
    case $password in *[!0-9a-f]*) return 0 ;; esac
    [ "${#password}" -eq 48 ] || return 0
    printf "set log_min_error_statement = 'panic';\nalter role \"%s\" with password '%s';\n" "$owner" "$password" \
        | compose "$1" exec -T postgres psql -q -v ON_ERROR_STOP=1 -U "$owner" -d "$(setting DB_DATABASE)"
}

# Iškrova daroma savininko prisijungimu: atkurtoje bazėje programos rolė teisių dar neturi.
dump() {
    [ "$(setting DATABASE_DUMP_ENABLED)" = true ] || return 0
    service=app
    [ "$separate" = false ] || service=migrate
    compose "$1" run --rm --no-deps "$service" php artisan ftdsk:dump-database
}

# Migracijos ir programos rolės teisės. Kol .env dar savininko duomenys, programos rolė sukuriama nauju vardu ir
# slaptažodžiu, o .env perrašomas tik tam pavykus: nepavykus migracijai .env lieka koks buvo.
migrate() {
    if [ "$separate" = false ]; then
        compose "$1" run --rm --no-deps app php artisan migrate --force
        return
    fi
    user=$(setting DB_USERNAME)
    if [ "$user" != "$(setting DB_OWNER_USERNAME db-owner.env)" ]; then
        compose "$1" run --rm --no-deps migrate
        return
    fi
    app_password=$(random_secret)
    # Slaptažodis – per aplinką, ne per komandinę eilutę.
    (export DB_APP_USERNAME="${user}_app" DB_APP_PASSWORD="$app_password"
        compose "$1" run --rm --no-deps -e DB_APP_USERNAME -e DB_APP_PASSWORD migrate) || return 1
    # Naujas .env pakeičiamas vienu „mv“ (nutrūkus lieka visas senas); „cp -p“ išsaugo jo teises.
    cp -p .env .env.new \
        && sed -e "s/^DB_USERNAME=.*/DB_USERNAME=${user}_app/" \
            -e "s/^DB_PASSWORD=.*/DB_PASSWORD=$app_password/" .env > .env.new \
        && mv .env.new .env \
        && echo "Programa nuo šiol jungiasi atskira duomenų bazės role; savininko duomenys – /srv/ftdsk/db-owner.env."
}

# Ar https://$1$2 per šį serverį atsako kodu $3 (ir, jei nurodyta, antrašte $4). Sertifikatas tikrinamas (išskyrus
# localhost, žr. insecure); pirmas sertifikatas gali užtrukti, todėl kartojama (~1 min, o kai nėra ryšio – iki ~3 min.).
answers() {
    code=$(curl -sS $insecure --max-time 10 --retry 12 --retry-delay 5 --retry-all-errors \
        --resolve "$1:443:127.0.0.1" -D .deploy.headers -o /dev/null -w '%{http_code}' "https://$1$2") \
        && [ "$code" = "$3" ] && { [ -z "${4:-}" ] || grep -qi "^$4:" .deploy.headers; } && return 0
    echo "https://$1$2: atsakymas ${code:-nėra}, laukta $3${4:+ su antrašte $4}."
    return 1
}

# Visi adresų tipai (D-378): pagrindinis, abu www (nukreipimas), galerijų domenas ir bet kuris fotografo subdomenas.
apex() { answers "$domain" /up 200; }

# Subdomeno „/“ programa atsako 404 (Subdomains::guard), todėl tikrinamas sertifikatas ir kelias iki PHP, o ne
# konkreti galerija. Antraštę Permissions-Policy deda tik programa (SecurityHeaders): 404 iš paties Caddy netinka.
names() {
    answers "www.$domain" /up 301 || return 1
    answers "www.$root" /up 301 || return 1
    # Galerijų domenas pats nieko nerodo: programa (CanonicalHost) prisijungimą nukreipia į pagrindinį.
    answers "$root" /login 301 Permissions-Policy || return 1
    case $(setting TLS_MODE) in
        '' | off)
            [ "$(setting FTDSK_SUBDOMAIN_LINKS)" != true ] \
                || echo "::warning::FTDSK_SUBDOMAIN_LINKS=true, bet TLS_MODE=off: galerijų adresai veda į subdomenus be sertifikato."
            echo "Subdomenas netikrinamas (TLS_MODE=off)."
            ;;
        *) answers "deploy-check.$root" / 404 Permissions-Policy ;;
    esac
}

# Paleidžia išleidimą. Prieš migracijas – duomenų bazės iškrova, jei ji įjungta: atsukus kodą schema lieka nauja,
# o iškrova leidžia grįžti ir su duomenimis. Grandinė per &&: funkcija kviečiama „if !“ viduje, kur set -e
# neveikia, o nepavykusi iškrova ar migracija turi sustabdyti viską.
bring_up() {
    detect_roles "$1" \
        && owner_file \
        && compose "$1" up -d --wait postgres \
        && owner_password "$1" \
        && dump "$1" \
        && migrate "$1" \
        && compose "$1" up -d --wait --wait-timeout 300 --remove-orphans
}

# Galerijų domeno, www ar subdomeno klaida (sertifikatas, DNS žetonas) išleidimo neatmeta (Q-110): kitaip ji sustabdytų ir skubų taisymą.
# Įspėjimą matys GitHub Actions, programos žurnalas ir perspėjimų kanalas.
check_names() {
    names && return 0
    echo "::warning::Veikia $1, bet www, galerijų domenas arba subdomenas neatsako. Patikrink TLS_MODE, caddy.env ir DNS."
    compose "$1" run --rm -T --no-deps app php artisan ftdsk:warn-names \
        || echo "::warning::Perspėjimas apie tai neišsiųstas (žr. išvestį aukščiau)."
}

# Paleidžia ir tikrina, ar svetainė atsako per HTTPS taip, kaip ją mato internetas: pagrindinis adresas privalo,
# visa kita – tik įspėja.
start() { bring_up "$1" && apex && check_names "$1"; }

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
    if ! { bring_up "$previous" && apex; }; then
        echo "::error::Grąžinti $previous nepavyko; nuorodos nepakeistos (current – $current). Svetainė gali neveikti: rašyk Claude."
        exit 1
    fi
    # Nuorodos keičiamos iškart, kai ankstesnis išleidimas jau veikia: www ar subdomeno klaida (sertifikatas, DNS
    # žetonas) nėra išleidimo klaida, o current turi rodyti tai, kas iš tikrųjų paleista.
    ln -sfn "releases/$previous" current
    ln -sfn "releases/$current" previous
    check_names "$previous"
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
