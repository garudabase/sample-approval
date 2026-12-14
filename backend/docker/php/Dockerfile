FROM php:8.4-cli-alpine AS dev

RUN apk add --no-cache \
        postgresql-dev \
        icu-dev \
        libsodium-dev \
        openssl \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        intl \
        sodium \
        opcache

WORKDIR /app

FROM dunglas/frankenphp:1-php8.4-alpine AS prod

RUN install-php-extensions \
        pdo_pgsql \
        intl \
        sodium \
        opcache

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    SERVER_NAME=:8080

WORKDIR /app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && php bin/console cache:clear --env=prod \
    && php bin/console assets:install public --env=prod

EXPOSE 8080
