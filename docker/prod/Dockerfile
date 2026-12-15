# Production images of the backend (T-064). Build context: the repository root.
#
#   docker build -f docker/prod/Dockerfile --target php   -t serversside-backend-php   .
#   docker build -f docker/prod/Dockerfile --target nginx -t serversside-backend-nginx .
#
# Normally built by docker-compose.prod.yml. The code is baked into the images: no source mounts,
# no dev dependencies (composer --no-dev), no tests.

FROM php:8.4-fpm AS base

# pcntl (bundled with PHP, no extra packages): lets messenger:consume in the scheduler service handle the stop signal
# and exit after the current message instead of being killed by Docker (T-154).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpq-dev \
    && docker-php-ext-install intl zip pdo_pgsql opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

WORKDIR /var/www/app


FROM base AS build

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

# Dependencies first: this layer is rebuilt only when composer.lock changes.
COPY app/composer.json app/composer.lock app/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY app/ ./

# APP_SECRET here is only for the cache warm-up, it is not stored: the real one comes from the environment at start.
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build-only php bin/console cache:warmup \
    && mkdir -p var/log var/share public/uploads \
    && rm -rf var/cache/prod/.gitkeep


FROM base AS php

# php.ini-production: display_errors off, error logging to stderr.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
# php-fpm only, the same file as in the dev image: functions that web requests must not have (T-155).
# The CLI (scheduler) does not read it.
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf

ENV APP_ENV=prod \
    APP_DEBUG=0

# The code belongs to root and is read-only for www-data (security R1).
COPY --from=build /var/www/app /var/www/app

# The workers do not need root. var/ and public/uploads are the only writable places.
RUN chown -R www-data:www-data /var/www/app/var /var/www/app/public/uploads
USER www-data

EXPOSE 9000


FROM nginx:1.30-alpine AS nginx

COPY docker/prod/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/app/public /var/www/app/public
# Same owner as in the php image: whichever container initialises the shared uploads volume first, php can write to it.
RUN mkdir -p /var/www/app/public/uploads && chown 33:33 /var/www/app/public/uploads
