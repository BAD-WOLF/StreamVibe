#!/usr/bin/env bash

# Confere o código do backend sem rodar a API (testes estáticos).
# Uso: ./run-quality.sh [conferência]
#
# NOTA (dez/2026): par do run-tests.sh, e no mesmo stack de teste
# (compose.test.yaml), que sobe junto com o de dev sem conflito. Cada
# conferência é um script do composer.json (qa:...), o mesmo que o CI roda.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

COMPOSE=(docker compose -f compose.test.yaml)

show_usage() {
    echo "Uso: ./run-quality.sh [conferência]"
    echo ""
    echo "Conferências:"
    echo "  phpstan   Tipos, null e consultas do Doctrine (phpstan.dist.neon)"
    echo "  all       Todas, uma de cada vez (padrão)"
}

run() {
    echo ""
    echo "🔎 $1"
    "${COMPOSE[@]}" exec -T -e COMPOSER_ALLOW_SUPERUSER=1 app composer --no-interaction "$2"
}

CHECK="${1:-all}"

case "$CHECK" in
    phpstan|all) ;;
    -h|--help)
        show_usage
        exit 0
        ;;
    *)
        echo "❌ Conferência desconhecida: $CHECK"
        show_usage
        exit 1
        ;;
esac

if ! docker info > /dev/null 2>&1; then
    echo "❌ O Docker não está rodando"
    exit 1
fi

echo "📋 Subindo o stack de teste (compose.test.yaml)..."
"${COMPOSE[@]}" up -d --wait

if [[ "$CHECK" == "phpstan" || "$CHECK" == "all" ]]; then
    run "PHPStan" qa:phpstan
fi

echo ""
echo "✅ Nada a corrigir"
