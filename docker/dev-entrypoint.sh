#!/bin/sh
set -e

# Vietinės aplinkos paleidimas: priklausomybės, .env, raktas, migracijos, originalų kibiras, serveris.

composer install --no-interaction

[ -f .env ] || cp .env.example .env

grep -q '^APP_KEY=.\+' .env || php artisan key:generate

php artisan migrate --force

php artisan ftdsk:originals-bucket

exec php artisan serve --host=0.0.0.0 --port=8000
