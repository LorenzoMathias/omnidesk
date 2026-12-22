FROM php:8.4-fpm-alpine

# Dependências de sistema e extensões PHP para Laravel 12 + PostgreSQL + Passport (OpenSSL)
RUN apk add --no-cache \
    bash \
    curl \
    git \
    icu-dev \
    libzip-dev \
    oniguruma-dev \
    openssl \
    postgresql-dev \
    postgresql-client \
    unzip \
    zip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
    && docker-php-ext-install -j$(nproc) \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        sockets \
        zip \
    && apk del .build-deps

# Composer 2 oficial
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# Ajustes PHP (memória, upload, opcache)
RUN { \
      echo "memory_limit=512M"; \
      echo "upload_max_filesize=25M"; \
      echo "post_max_size=25M"; \
      echo "expose_php=Off"; \
      echo "opcache.enable=1"; \
      echo "opcache.validate_timestamps=1"; \
      echo "opcache.revalidate_freq=0"; \
    } > /usr/local/etc/php/conf.d/omnidesk.ini

WORKDIR /var/www/html

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["php-fpm"]
