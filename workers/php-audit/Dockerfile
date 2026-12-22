FROM php:8.4-cli-alpine

RUN apk add --no-cache \
        librdkafka \
        libpq \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        librdkafka-dev \
        postgresql-dev \
        linux-headers \
    && docker-php-ext-install -j$(nproc) pdo_pgsql pgsql pcntl \
    && pecl install rdkafka \
    && docker-php-ext-enable rdkafka \
    && apk del .build-deps

WORKDIR /app

COPY src ./src
COPY worker.php ./worker.php

RUN adduser -D -u 1000 worker
USER worker

CMD ["php", "/app/worker.php"]
