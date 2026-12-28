#!/usr/bin/env bash

# Analisa o backend com o SonarQube nesta máquina, sem conta em lugar nenhum.
# Uso: ./run-sonar.sh
#
# NOTA (dez/2026): o SonarQube junta num site a cobertura, os testes e o que o
# PHPStan, o Psalm e o PHP_CodeSniffer apontam, e procura mais: bugs, falhas de
# segurança, trechos repetidos e código complicado demais. O CI faz o mesmo em
# todo PR, com estes passos e um SonarQube que só dura a execução.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

SONAR=(docker compose -f compose.sonar.yaml)
TEST=(docker compose -f compose.test.yaml)
URL=http://localhost:9000
PROJECT=BAD-WOLF_StreamVibe
# a senha e a chave deste SonarQube, criadas aqui (fora do git)
STATE=.sonar

show_usage() {
    echo "Uso: ./run-sonar.sh [passo]"
    echo ""
    echo "Sem passo, faz tudo: testes com cobertura, as outras conferências e a análise."
    echo ""
    echo "Passos:"
    echo "  start     Sobe o SonarQube e cria a senha e a chave de acesso dele"
    echo "  scan      Analisa com os relatórios que já estão em reports/"
    echo "  summary   Mostra aqui o que a última análise achou"
    echo "  stop      Para o SonarQube (as análises ficam guardadas)"
    echo "  reset     Apaga o SonarQube e tudo que ele guardou"
}

api() {
    curl -fsS -K "$STATE/login" "$URL/api/$1" "${@:2}"
}

start() {
    echo "📋 Subindo o SonarQube (na primeira vez leva alguns minutos)..."
    "${SONAR[@]}" up -d sonarqube

    SECONDS=0
    until curl -fs --max-time 5 "$URL/api/system/status" | grep -q '"status":"UP"'; do
        if (( SECONDS >= 600 )); then
            echo "❌ O SonarQube não respondeu em 10 minutos. O log dele:"
            "${SONAR[@]}" logs --tail=50 sonarqube
            exit 1
        fi
        sleep 3
    done

    [[ -s "$STATE/token" ]] && return

    # Ele nasce com admin/admin. A senha nova é sorteada e só fica nesta máquina.
    mkdir -p "$STATE"
    chmod 700 "$STATE"
    local password
    password="Sonar-$(od -An -N 16 -t x1 /dev/urandom | tr -d ' \n')"
    curl -fsS -u admin:admin "$URL/api/users/change_password" \
        -d login=admin -d previousPassword=admin --data-urlencode "password=$password" || {
        echo "❌ Este SonarQube já tem outra senha. Comece de novo com ./run-sonar.sh reset"
        exit 1
    }
    printf 'user = "admin:%s"\n' "$password" > "$STATE/login"
    printf '%s\n' "$password" > "$STATE/password"

    # O conjunto completo de regras: o que vem ligado olha menos da metade delas.
    local language
    for language in php docker xml web; do
        api qualityprofiles/set_default -d "language=$language" --data-urlencode "qualityProfile=Sonar way comprehensive"
    done

    # a chave por último: com ela aqui, o start não repete estes passos
    api user_tokens/generate -d name=run-sonar -d type=GLOBAL_ANALYSIS_TOKEN \
        | sed -E 's/.*"token":"([^"]+)".*/\1/' > "$STATE/token"
}

reports() {
    ./run-tests.sh all --coverage
    echo ""
    echo "🔎 PHPStan, Psalm e PHP_CodeSniffer"
    "${TEST[@]}" exec -T -e COMPOSER_ALLOW_SUPERUSER=1 app composer --no-interaction qa:reports
    "${TEST[@]}" cp app:/app/reports . > /dev/null 2>&1
}

scan() {
    echo ""
    echo "🔎 SonarQube"
    SONAR_TOKEN="$(cat "$STATE/token")" "${SONAR[@]}" --profile scan run --rm scanner -Dsonar.working.directory=/tmp/scannerwork -Dsonar.qualitygate.wait=true
}

summary() {
    {
        api issues/search -G -d "components=$PROJECT" -d issueStatuses=OPEN,CONFIRMED -d ps=500
        echo
        api hotspots/search -G -d "project=$PROJECT" -d status=TO_REVIEW -d ps=500
        echo
        api measures/component -G -d "component=$PROJECT" \
            -d metricKeys=ncloc,tests,coverage,duplicated_lines_density,cognitive_complexity
        echo
    } | "${PHP[@]}" tests/sonar.php summary
}

# o PHP do stack de teste; no CI, o da própria máquina
PHP=("${TEST[@]}" exec -T app php)
[[ "${CI:-}" == true ]] && PHP=(php)

case "${1:-all}" in
    all)
        start
        reports
        scan
        echo ""
        echo "🌐 $URL  usuário: admin  senha: $(cat "$STATE/password")"
        echo ""
        summary
        ;;
    start) start ;;
    scan) scan ;;
    summary) summary ;;
    stop) "${SONAR[@]}" stop ;;
    reset)
        "${SONAR[@]}" down -v
        rm -rf "$STATE"
        ;;
    -h|--help) show_usage ;;
    *)
        echo "❌ Passo desconhecido: $1"
        show_usage
        exit 1
        ;;
esac
