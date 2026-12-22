#!/bin/sh
set -eu

cd /var/www/html

# Garante diretórios mínimos de storage quando o projeto Laravel já existir
if [ -f "artisan" ]; then
    mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

    # Instala dependências PHP se vendor ainda não existir
    if [ ! -f "vendor/autoload.php" ]; then
        echo "[backend] Instalando dependências Composer..."
        composer install --no-interaction --prefer-dist
    fi

    # Cria .env a partir do .env.example se não existir
    if [ ! -f ".env" ] && [ -f ".env.example" ]; then
        cp .env.example .env
    fi

    # Gera APP_KEY automaticamente se estiver vazia
    if [ -f ".env" ] && grep -q '^APP_KEY=$' .env; then
        echo "[backend] Gerando APP_KEY..."
        php artisan key:generate --force --no-interaction
    fi

    # Gera chaves RSA-2048 do Laravel Passport automaticamente se não existirem
    # (mantidas fora do Git via .gitignore)
    PRIVATE_KEY="storage/oauth-private.key"
    PUBLIC_KEY="storage/oauth-public.key"

    if [ ! -f "$PRIVATE_KEY" ] || [ ! -f "$PUBLIC_KEY" ]; then
        echo "[backend] Gerando par de chaves RSA-2048 do Passport em storage/..."
        openssl genrsa -out "$PRIVATE_KEY" 2048 2>/dev/null
        openssl rsa -in "$PRIVATE_KEY" -pubout -out "$PUBLIC_KEY" 2>/dev/null
    fi

    # Permissões compatíveis com league/oauth2-server CryptKey (sem permissão para outros)
    chown -R www-data:www-data storage bootstrap/cache
    chmod 600 "$PRIVATE_KEY"
    chmod 644 "$PUBLIC_KEY"
fi

# Aguarda o PgBouncer responder antes de subir o PHP-FPM
if [ -n "${DB_HOST:-}" ] && [ -n "${DB_PORT:-}" ]; then
    echo "[backend] Aguardando PgBouncer em ${DB_HOST}:${DB_PORT}..."
    RETRIES=30
    until pg_isready -h "$DB_HOST" -p "$DB_PORT" -U "${DB_USERNAME:-omnidesk}" >/dev/null 2>&1 || [ "$RETRIES" -eq 0 ]; do
        RETRIES=$((RETRIES - 1))
        sleep 1
    done
fi

exec "$@"
