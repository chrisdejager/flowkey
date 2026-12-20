# base: what every environment needs; dev and prod build on it. pcntl lets the worker's messenger:consume stop after
# the message it is on when Docker sends SIGTERM (a deploy), instead of being killed after stop_grace_period.
FROM php:8.5-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev unzip \
    && docker-php-ext-install pdo_pgsql intl pcntl \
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

# prod: the app itself, for the preview build (compose.deploy.yml). Built in CI with the repo as the extra build
# context "app" (docker buildx build docker/php --target prod --build-context app=.), so this Dockerfile stays the
# one place for PHP and its extensions. Only the files the app runs on are copied, never vendor/ or var/ from disk.
FROM base AS prod

ENV APP_ENV=prod APP_DEBUG=0
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=app api/composer.json api/composer.lock api/symfony.lock /app/
# The optional build secret ca-certificates is a CA bundle for Composer to trust instead of the image's own
# (Makefile: BUILD_CA_CERTS). Without it (CI, a laptop) nothing changes.
RUN --mount=type=secret,id=ca-certificates \
    if [ -s /run/secrets/ca-certificates ]; then export SSL_CERT_FILE=/run/secrets/ca-certificates; fi \
    && COMPOSER_HOME=/tmp/composer composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress \
    && rm -rf /tmp/composer
COPY --from=app api/.env /app/.env
COPY --from=app api/bin /app/bin
COPY --from=app api/config /app/config
COPY --from=app api/migrations /app/migrations
COPY --from=app api/public /app/public
COPY --from=app api/src /app/src
# Next to /app, as in compose.yaml: make e2e seeds the preview with ../fixtures/exportify-sample (a preview's own
# first start seeds the made-up library, which the seed makes in PHP).
COPY --from=app fixtures /fixtures
COPY prod-entrypoint.sh /usr/local/bin/prod-entrypoint.sh
COPY php-fpm.d/zz-ondemand.conf /usr/local/etc/php-fpm.d/zz-ondemand.conf
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && rm /usr/bin/composer \
    && mkdir -p var/fake-source \
    && bin/console cache:warmup \
    && chown -R www-data:www-data var

# Not root: PHP-FPM and the console run as www-data, who owns var/ (the cache and the fake source's state volume).
USER www-data
ENTRYPOINT ["prod-entrypoint.sh"]
CMD ["php-fpm"]
