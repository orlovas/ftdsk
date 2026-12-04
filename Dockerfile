# Vietinės kūrimo aplinkos atvaizdas. Serverio atvaizdas atsiras su PR 7.
FROM php:8.4-cli

# Vaizdų apdorojimas (PR 3): php-vips kalba su libvips per FFI. HEIC skaito libheif su libde265 (dekoduoti),
# o x265 (kodavimas) reikalingas tik testams, kurie sugeneruoja HEIC failą. TIFF, JPEG, PNG, WebP ir lcms
# (spalvų profiliai) ateina su libvips42t64.
# Duomenų bazės iškrovai (D-147): pg_dump ir pg_restore tos pačios versijos kaip serveris (compose „postgres“) ir age.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev libicu-dev libzip-dev libffi-dev \
        libvips42t64 libvips-tools libheif-plugin-libde265 libheif-plugin-x265 \
        postgresql-client-17 age \
    && docker-php-ext-install pdo_pgsql intl zip pcntl ffi \
    && echo 'ffi.enable=1' > "$PHP_INI_DIR/conf.d/zz-ffi-enable.ini" \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

CMD ["sh", "docker/dev-entrypoint.sh"]
