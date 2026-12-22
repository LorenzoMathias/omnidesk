#!/bin/sh
set -eu

cd /app

if [ ! -f "package.json" ]; then
    echo "[frontend] package.json ainda não encontrado. Aguardando implementação do Nuxt 3 (Etapa 3)."
    exec tail -f /dev/null
fi

if [ ! -d "node_modules" ] || [ -z "$(ls -A node_modules 2>/dev/null)" ]; then
    echo "[frontend] Instalando dependências NPM..."
    npm install
fi

exec "$@"
