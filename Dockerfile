# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.4-bookworm AS php

ARG APP_UID=1001
ARG APP_GID=1001
WORKDIR /app

RUN install-php-extensions gd pdo_mysql opcache zip \
    && groupmod --gid "$APP_GID" www-data \
    && usermod --uid "$APP_UID" --gid "$APP_GID" www-data \
    && setcap -r /usr/local/bin/frankenphp \
    && chown -R www-data:www-data /config/caddy /data/caddy
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-scp.ini

FROM php AS composer-base
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./

FROM composer-base AS tests
RUN --mount=type=cache,target=/tmp/composer/cache \
    COMPOSER_CACHE_DIR=/tmp/composer/cache composer install --prefer-dist --no-interaction --no-progress --no-scripts
COPY . .
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs
RUN --network=none APP_KEY="$(php artisan key:generate --show)" vendor/bin/phpunit

FROM composer-base AS vendor
RUN --mount=type=cache,target=/tmp/composer/cache \
    COMPOSER_CACHE_DIR=/tmp/composer/cache composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM assets AS frontend-tests
COPY tests/js ./tests/js
RUN --network=none npm run test:ui

FROM tests AS browser-tests
COPY --from=assets /usr/local/bin/node /usr/local/bin/node
COPY --from=assets /app/node_modules ./node_modules
COPY --from=assets /app/public/build ./public/build
RUN node node_modules/playwright/cli.js install --with-deps chromium
RUN --network=none node --test tests/browser/planner.test.mjs

FROM php AS production
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY artisan composer.json ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/start-production.sh /usr/local/bin/start-production
COPY --chmod=755 docker/run-scheduler.sh /usr/local/bin/run-scp-scheduler

RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && ln -s /app/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr TEAM_WORKFLOW_ENABLED=true
USER www-data
RUN php artisan package:discover --ansi \
    && frankenphp validate --config /etc/frankenphp/Caddyfile --adapter caddyfile

EXPOSE 8080
CMD ["/usr/local/bin/start-production"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s \
    CMD ["php", "-r", "exit(@file_get_contents('http://127.0.0.1:8080/up') === false ? 1 : 0);"]
