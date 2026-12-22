#!/bin/sh
set -eu

: "${DB_HOST:=postgres}"
: "${DB_PORT:=5432}"
: "${DB_NAME:=omnidesk}"
: "${DB_USER:=omnidesk}"
: "${DB_PASSWORD:=omnidesk_secret_dev}"
: "${PGBOUNCER_MAX_CLIENT_CONN:=200}"
: "${PGBOUNCER_DEFAULT_POOL_SIZE:=20}"
: "${PGBOUNCER_MIN_POOL_SIZE:=5}"
: "${PGBOUNCER_RESERVE_POOL_SIZE:=5}"

export DB_HOST DB_PORT DB_NAME DB_USER DB_PASSWORD \
       PGBOUNCER_MAX_CLIENT_CONN PGBOUNCER_DEFAULT_POOL_SIZE \
       PGBOUNCER_MIN_POOL_SIZE PGBOUNCER_RESERVE_POOL_SIZE

# Renderiza pgbouncer.ini a partir do template
envsubst < /etc/pgbouncer/pgbouncer.ini.template > /etc/pgbouncer/pgbouncer.ini

# Gera userlist.txt dinamicamente (sem credenciais hardcoded no repositório).
# Com auth_type=scram-sha-256 e senha em texto no userlist.txt dentro do container,
# o PgBouncer negocia SCRAM-SHA-256 tanto com clientes quanto com o PostgreSQL 16.
ESCAPED_PASS=$(printf '%s' "$DB_PASSWORD" | sed 's/"/""/g')
printf '"%s" "%s"\n' "$DB_USER" "$ESCAPED_PASS" > /etc/pgbouncer/userlist.txt

chown pgbouncer:pgbouncer /etc/pgbouncer/pgbouncer.ini /etc/pgbouncer/userlist.txt
chmod 600 /etc/pgbouncer/userlist.txt

exec su-exec pgbouncer pgbouncer /etc/pgbouncer/pgbouncer.ini
