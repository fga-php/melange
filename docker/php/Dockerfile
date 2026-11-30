ARG PHP_VERSION=8.5
ARG INSTALL_PCOV=0

FROM golang:1.27-alpine AS melange

RUN CGO_ENABLED=0 go install github.com/pthm/melange@v0.11.0

FROM php:${PHP_VERSION}-cli-bookworm

ARG INSTALL_PCOV

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=ghcr.io/casey/just:1.59.0 /just /usr/local/bin/just
COPY --from=ghcr.io/php/pie:bin /pie /usr/local/bin/pie
COPY --from=melange /go/bin/melange /usr/local/bin/melange
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-fga.ini

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libzip-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" intl mbstring pdo_pgsql zip bcmath sockets \
    && chmod +x /usr/local/bin/pie \
    && if [ "$INSTALL_PCOV" = "1" ]; then pie install --no-cache pecl/pcov; fi \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -f /usr/local/bin/pie \
    && rm -rf /var/lib/apt/lists/*

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    HOME=/tmp

RUN mkdir -p /tmp/composer && chmod 777 /tmp/composer

WORKDIR /app
