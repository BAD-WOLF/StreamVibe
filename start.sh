#!/usr/bin/env bash

# Sobe o backend do StreamVibe em dev e mostra o endereço da documentação da API.
# Uso: ./start.sh
#
# NOTA (dez/2026): criado para não ser preciso montar comandos no terminal. Usa
# o docker/deploy-dev.sh (build + up): a imagem leva uma cópia do código, então
# é refeita a cada vez, e o entrypoint roda as migrations. O front é outro
# projeto e tem o start.sh dele (assets/react/start.sh).

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

PORT=8000
WAIT_SECONDS=180

./docker/deploy-dev.sh build
./docker/deploy-dev.sh up

echo "📋 Esperando a API responder..."
SECONDS=0
until curl -fs -o /dev/null --max-time 5 "http://localhost:${PORT}/health"; do
    if (( SECONDS >= WAIT_SECONDS )); then
        echo "❌ A API não respondeu em ${WAIT_SECONDS}s. Veja o log: ./docker/deploy-dev.sh logs-app"
        exit 1
    fi
    sleep 2
done

# No WSL2, o IP da máquina: abre no navegador do Windows e em outros aparelhos.
HOST="$(hostname -I 2> /dev/null | awk '{print $1}' || true)"

echo ""
echo "✅ API no ar: http://${HOST:-localhost}:${PORT}/pt_BR/api/docs"
