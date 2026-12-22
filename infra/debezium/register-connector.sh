#!/usr/bin/env bash
set -euo pipefail

DEBEZIUM_URL="${DEBEZIUM_URL:-http://debezium:8083}"
CONNECTOR_NAME="${CONNECTOR_NAME:-omnidesk-postgres-connector}"
CONFIG_FILE="${CONFIG_FILE:-/scripts/postgres-connector.json}"

POSTGRES_DB="${POSTGRES_DB:-omnidesk}"
POSTGRES_USER="${POSTGRES_USER:-omnidesk}"
POSTGRES_PASSWORD="${POSTGRES_PASSWORD:-omnidesk_secret_dev}"

echo "[debezium-init] Aguardando Debezium Connect em ${DEBEZIUM_URL}..."
for i in $(seq 1 60); do
  if curl -sf "${DEBEZIUM_URL}/connectors" > /dev/null; then
    break
  fi
  if [ "$i" -eq 60 ]; then
    echo "[debezium-init] ERRO: Debezium Connect não respondeu dentro do tempo limite." >&2
    exit 1
  fi
  sleep 2
done

PAYLOAD=$(sed \
  -e "s|\${POSTGRES_DB}|${POSTGRES_DB}|g" \
  -e "s|\${POSTGRES_USER}|${POSTGRES_USER}|g" \
  -e "s|\${POSTGRES_PASSWORD}|${POSTGRES_PASSWORD}|g" \
  "${CONFIG_FILE}")

echo "[debezium-init] Registrando/atualizando conector '${CONNECTOR_NAME}' (idempotente via PUT)..."
HTTP_CODE=$(curl -sS -o /tmp/connector-response.json -w "%{http_code}" \
  -X PUT \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  --data "${PAYLOAD}" \
  "${DEBEZIUM_URL}/connectors/${CONNECTOR_NAME}/config")

if [ "${HTTP_CODE}" -lt 200 ] || [ "${HTTP_CODE}" -ge 300 ]; then
  echo "[debezium-init] ERRO ao registrar conector (HTTP ${HTTP_CODE}):" >&2
  cat /tmp/connector-response.json >&2
  exit 1
fi

echo "[debezium-init] Conector registrado com sucesso (HTTP ${HTTP_CODE})."

for i in $(seq 1 30); do
  STATUS=$(curl -sf "${DEBEZIUM_URL}/connectors/${CONNECTOR_NAME}/status" || true)
  if echo "${STATUS}" | grep -q '"state":"FAILED"'; then
    echo "[debezium-init] ERRO: Conector/task falhou:" >&2
    echo "${STATUS}" >&2
    exit 1
  fi
  if echo "${STATUS}" | grep -q '"connector":{"state":"RUNNING"' && echo "${STATUS}" | grep -q '"tasks":\[{"id":0,"state":"RUNNING"'; then
    echo "[debezium-init] Status do conector: ${STATUS}"
    exit 0
  fi
  sleep 2
done

echo "[debezium-init] AVISO: Conector registrado, mas ainda não reportou RUNNING:" >&2
curl -sS "${DEBEZIUM_URL}/connectors/${CONNECTOR_NAME}/status" >&2
exit 1
