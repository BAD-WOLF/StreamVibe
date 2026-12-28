#!/usr/bin/env bash

# Confere o código do backend sem rodar a API (testes estáticos).
# Uso: ./run-quality.sh [conferência]
#      ./run-quality.sh fix
#
# NOTA (dez/2026): par do run-tests.sh, e no mesmo stack de teste
# (compose.test.yaml), que sobe junto com o de dev sem conflito. Cada
# conferência é um script do composer.json (qa:...), o mesmo que o CI roda.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

COMPOSE=(docker compose -f compose.test.yaml)

show_usage() {
    echo "Uso: ./run-quality.sh [conferência]"
    echo "     ./run-quality.sh fix"
    echo ""
    echo "Conferências:"
    echo "  phpstan   Tipos, null e consultas do Doctrine (phpstan.dist.neon)"
    echo "  psalm     Injeção de SQL e de comandos, e o que o PHPStan não vê (psalm.xml)"
    echo "  phpcs     Estilo: o padrão do Symfony (phpcs.xml.dist)"
    echo "  all       Todas, uma de cada vez (padrão)"
    echo ""
    echo "fix conserta sozinho o que o phpcs apontar, menos o que pede uma escolha sua."
}

run() {
    echo ""
    echo "🔎 $1"
    "${COMPOSE[@]}" exec -T -e COMPOSER_ALLOW_SUPERUSER=1 app composer --no-interaction "$2"
}

CHECK="${1:-all}"

case "$CHECK" in
    phpstan|psalm|phpcs|fix|all) ;;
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

if [[ "$CHECK" == "fix" ]]; then
    run "PHP_CodeSniffer, consertando" qa:fix
    exit 0
fi

if [[ "$CHECK" == "phpstan" || "$CHECK" == "all" ]]; then
    run "PHPStan" qa:phpstan
fi

if [[ "$CHECK" == "psalm" || "$CHECK" == "all" ]]; then
    run "Psalm" qa:psalm
fi

if [[ "$CHECK" == "phpcs" || "$CHECK" == "all" ]]; then
    run "PHP_CodeSniffer" qa:phpcs
fi

echo ""
echo "✅ Nada a corrigir"
