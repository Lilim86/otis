# Imagen del backend (Laravel) del sistema OTIS.
# Sirve la API y las páginas de Laravel con FrankenPHP (servidor web + PHP en un solo proceso).
#
#   Etapa 1 "vendor":  instala las dependencias de PHP con Composer.
#   Etapa 2 "assets":  compila el CSS/JS de las vistas de Laravel (Jetstream) con Vite.
#   Etapa 3 "app":     imagen final con PHP, el código, vendor/ y public/build/.

# ---------- 1) Dependencias de PHP ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ---------- 2) CSS y JS de las vistas de Laravel ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
# Tailwind busca las clases también en las vistas de Jetstream (vendor/)
COPY --from=vendor /app/vendor/laravel ./vendor/laravel
RUN npm run build

# ---------- 3) Imagen final ----------
FROM dunglas/frankenphp:1-php8.4-alpine AS app

# Extensiones de PHP que usa el sistema: PostgreSQL, PDFs (gd), zip, idioma (intl), etc.
RUN install-php-extensions pdo_pgsql pgsql gd zip intl bcmath exif pcntl opcache \
 && apk add --no-cache tzdata

ENV TZ=America/La_Paz \
    SERVER_NAME=":8000" \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-otis.ini

WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/entrypoint.sh /usr/local/bin/otis-entrypoint

RUN chmod +x /usr/local/bin/otis-entrypoint \
 && rm -f public/storage && ln -s /app/storage/app/public public/storage \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
             storage/logs storage/app/public storage/app/private bootstrap/cache \
 && chmod -R a+rwX storage bootstrap/cache

EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=10 \
  CMD wget -q -O /dev/null http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["otis-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
