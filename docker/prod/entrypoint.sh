#!/bin/sh
set -e

# Serverio konteinerio paleidimas: nustatymai, maršrutai ir šablonai sukompiliuojami iš aplinkos (env_file .env serveryje),
# tada paleidžiama paslaugos komanda (php-fpm, queue:work, schedule:work). Migracijos čia neleidžiamos: jas leidžia
# išleidimas (docker/prod/deploy.sh) vieną kartą prieš perkraunant paslaugas.
php artisan optimize --no-ansi

exec "$@"
