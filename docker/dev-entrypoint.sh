#!/bin/sh
set -e

# Vietinės aplinkos paleidimas: priklausomybės, .env, raktas, migracijos, originalų kibiras, serveris.

composer install --no-interaction

[ -f .env ] || cp .env.example .env

# Nauji PR prideda kintamųjų: ko .env dar neturi, perkeliama iš .env.example.
# Kintamieji turi būti faile, o ne compose aplinkoje: „artisan serve“ serverio procesui
# perduoda tik .env turinį.
[ -z "$(tail -c1 .env)" ] || echo >> .env
grep -E '^[A-Z_]+=' .env.example | while IFS= read -r line; do
    grep -q "^${line%%=*}=" .env || printf '%s\n' "$line" >> .env
done

grep -q '^APP_KEY=.\+' .env || php artisan key:generate

php artisan migrate --force

php artisan ftdsk:originals-bucket

exec php artisan serve --host=0.0.0.0 --port=8000
