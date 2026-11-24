# base: what every environment needs (later also the prod stage builds on this)
FROM php:8.5-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev unzip \
    && docker-php-ext-install pdo_pgsql intl \
    && rm -rf /var/lib/apt/lists/*

COPY php-fpm.d/zz-access-log.conf /usr/local/etc/php-fpm.d/zz-access-log.conf

WORKDIR /app

# dev: tooling for local development
FROM base AS dev

RUN pecl install xdebug \
    && docker-php-ext-enable xdebug
COPY conf.d/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer
