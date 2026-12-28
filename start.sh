#!/usr/bin/env bash

# Sobe o backend do StreamVibe em dev e mostra o endereço da documentação da API.
# Uso: ./start.sh
#
# NOTA (dez/2026): criado para não ser preciso montar comandos no terminal. Usa
# o docker/deploy-dev.sh (build + up): a imagem leva uma cópia do código, então
# é refeita a cada vez, e o entrypoint roda as migrations. O front é outro
# projeto e tem o start.sh dele (assets/react/start.sh); aqui só a pasta dele
# acompanha a versão que o back aponta.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

PORT=8000
WAIT_SECONDS=180

# Leva o front e as wikis para o commit que este repositório aponta, que é sempre o
# mais novo: depois de um git pull, o git status fica limpo sem outro comando. Cada um
# só anda para a frente, no branch em que está; o que tem trabalho seu fica como está.
update_submodules() {
    local commit path

    while read -r commit path; do
        path="$1/${path}"
        # nunca foi baixado: não é aqui que se decide isso
        [[ -e "${path}/.git" ]] || continue

        if ! git -C "$path" merge-base --is-ancestor "$commit" HEAD 2> /dev/null; then
            # sem o < /dev/null, o ssh engoliria o resto da lista
            if git -C "$path" fetch --quiet origin < /dev/null 2> /dev/null && git -C "$path" merge --quiet --ff-only "$commit" > /dev/null 2>&1; then
                echo "📋 ${path#./} foi para a versão nova"
            else
                echo "⚠️  ${path#./} ficou como está: tem trabalho seu, ou não deu para baixar a versão nova"
            fi
        fi

        update_submodules "$path"
    done < <(git -C "$1" ls-files --stage | awk '$1 == "160000" {print $2, $4}')
}

if git rev-parse --is-inside-work-tree > /dev/null 2>&1; then
    update_submodules .
fi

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
