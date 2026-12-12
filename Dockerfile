# Vienas failas, keli tikslai (target): „base“ – bendros bibliotekos, „prod“ – serverio programa (php-fpm, be dev
# priklausomybių), „web“ – Caddy su viešais failais, „dev“ – vietinė aplinka. compose.yaml renkasi „dev“ aiškiai.
# Nuo 8.6 oficialus atvaizdas nebeturi įkompiliuoto mbstring (diegiame patys) ir surenkamas tik ZTS.
FROM php:8.6-fpm AS base

# Vaizdų apdorojimas (PR 3): php-vips kalba su libvips per FFI. HEIC skaito libheif su libde265 (dekoduoti).
# TIFF, JPEG, PNG, WebP ir lcms (spalvų profiliai) ateina su libvips42t64.
# Duomenų bazės iškrovai (D-147): pg_dump ir pg_restore tos pačios versijos kaip serveris (compose „postgres“) ir age.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev libffi-dev libonig-dev \
        libvips42t64 libvips-tools libheif-plugin-libde265 \
        postgresql-client-17 age \
    && docker-php-ext-install pdo_pgsql intl zip pcntl ffi mbstring \
    && echo 'ffi.enable=1' > "$PHP_INI_DIR/conf.d/zz-ffi-enable.ini" \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Composer priklausomybės be dev paketų. Atskiras etapas: kodo pakeitimas nepersiunčia vendor iš naujo.
FROM base AS prod-vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

# Serverio programa. Tas pats atvaizdas ir php-fpm (paslauga „app“), ir darbuotojams bei tvarkaraščiui (php CLI).
FROM base AS prod
# OPcache nuo PHP 8.5 įkompiliuotas į patį PHP, atskirai diegti nereikia.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-ftdsk.ini"
COPY docker/prod/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-ftdsk.conf
COPY --from=prod-vendor /usr/bin/composer /usr/bin/composer
COPY --from=prod-vendor /app/vendor ./vendor
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && rm /usr/bin/composer \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["sh", "docker/prod/entrypoint.sh"]
CMD ["php-fpm"]

# Caddy su Cloudflare DNS moduliu (G5: *.ftd.sk sertifikatas per DNS-01). Modulis surenkamas čia, o ne parsisiunčiamas paleidžiant.
FROM caddy:2.10-builder AS caddy-build
RUN xcaddy build --with github.com/caddy-dns/cloudflare@v0.2.4

# Caddy (HTTPS) su viešais failais (css, js, uppy). PHP užklausas perduoda paslaugai „app“ (docker/prod/Caddyfile).
FROM caddy:2.10 AS web
COPY --from=caddy-build /usr/bin/caddy /usr/bin/caddy
COPY --from=prod /app/public /srv/public
COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
COPY docker/prod/tls /etc/caddy/tls

# Vietinė kūrimo aplinka: git ir composer priklausomybėms, x265 – tik testams, kurie sugeneruoja HEIC failą.
FROM base AS dev
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libheif-plugin-x265 \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
CMD ["sh", "docker/dev-entrypoint.sh"]
