FROM php:8.4-fpm

# pcntl (bundled with PHP, no extra packages): lets messenger:consume in the scheduler service handle the stop signal
# and exit after the current message instead of being killed by Docker (T-154).
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev libpq-dev \
    && docker-php-ext-install intl zip pdo_pgsql opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# php-fpm only: functions that web requests must not have (T-155). Baked into the image, not mounted.
COPY fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf

RUN git config --global --add safe.directory /var/www/app

WORKDIR /var/www/app
