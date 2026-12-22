#!/usr/bin/env bash
set -euo pipefail

# Script de verificação ponta a ponta da Etapa 1 (Fase 2 — CDC + Kafka KRaft + Debezium)
# Uso: ./infra/debezium/verify-cdc.sh

if [ -f ".env" ]; then
  set -a
  # shellcheck disable=SC1091
  source ".env"
  set +a
fi

DEBEZIUM_PORT="${DEBEZIUM_PORT:-8083}"
POSTGRES_USER="${POSTGRES_USER:-omnidesk}"
POSTGRES_DB="${POSTGRES_DB:-omnidesk}"
POSTGRES_PASSWORD="${POSTGRES_PASSWORD:-omnidesk_secret_dev}"
CONNECTOR_NAME="omnidesk-postgres-connector"
TOPICS=(
  "omnidesk.public.tickets"
  "omnidesk.public.ticket_comments"
  "omnidesk.public.kb_articles"
)

echo "=== 1. Verificando wal_level e REPLICA IDENTITY no PostgreSQL ==="
docker compose exec -T -e PGPASSWORD="${POSTGRES_PASSWORD}" postgres psql -U "${POSTGRES_USER}" -d "${POSTGRES_DB}" -c "
SHOW wal_level;
SELECT relname,
       CASE relreplident
         WHEN 'd' THEN 'default'
         WHEN 'f' THEN 'full'
         WHEN 'i' THEN 'index'
         WHEN 'n' THEN 'nothing'
       END AS replica_identity
FROM pg_class
WHERE relname IN ('tickets', 'ticket_comments', 'kb_articles')
ORDER BY relname;
SELECT pubname, schemaname, tablename
FROM pg_publication_tables
WHERE pubname = 'omnidesk_cdc_pub'
ORDER BY tablename;
"

echo "=== 2. Verificando status do conector Debezium ==="
curl -sf "http://localhost:${DEBEZIUM_PORT}/connectors/${CONNECTOR_NAME}/status"
echo ""

echo "=== 3. Listando tópicos CDC no Kafka ==="
docker compose exec -T kafka /opt/kafka/bin/kafka-topics.sh \
  --bootstrap-server localhost:9092 \
  --list | grep -E '^omnidesk\.public\.' || true

echo "=== 4. Inspecionando mensagens nos 3 tópicos de domínio ==="
for topic in "${TOPICS[@]}"; do
  echo "--- Tópico: ${topic} ---"
  docker compose exec -T kafka /opt/kafka/bin/kafka-console-consumer.sh \
    --bootstrap-server localhost:9092 \
    --topic "${topic}" \
    --from-beginning \
    --max-messages 3 \
    --timeout-ms 5000 2>/dev/null || echo "(sem mensagens ainda ou timeout atingido)"
done
