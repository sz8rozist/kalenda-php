# Éles image: a Vue felület (build) + a Symfony API egyetlen FrankenPHP (Caddy + PHP) konténerben.
# Build: `docker compose -f docker-compose.prod.yml build` a repó gyökeréből.

# 1) Felület
FROM node:22-alpine AS web
WORKDIR /web
COPY web/package.json web/package-lock.json ./
RUN npm ci
COPY web/ ./
# A böngészős hibajelentő (GlitchTip / Sentry) publikus DSN-je; üresen nincs hibajelentés
ARG VITE_SENTRY_DSN=
ENV VITE_SENTRY_DSN=$VITE_SENTRY_DSN
RUN npm run build

# 2) API + futtatókörnyezet
FROM dunglas/frankenphp:1-php8.4 AS app

RUN install-php-extensions pdo_mysql intl zip opcache bcmath gd exif

COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-kalenda.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APP_ENV=prod \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app
COPY api/composer.json api/composer.lock api/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY api/ ./
# A build idejére csak álértékek kellenek (a valódi titkok futásidőben jönnek az .env.prod-ból).
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && APP_SECRET=build DATABASE_URL="mysql://x:x@127.0.0.1:3306/x?serverVersion=10.11.2-MariaDB&charset=utf8mb4" \
       php bin/console cache:warmup \
    && php bin/console assets:install public \
    && mkdir -p var/storage var/log

COPY --from=web /web/dist /srv/web
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile

EXPOSE 80 443
