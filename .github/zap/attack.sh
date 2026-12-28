#!/usr/bin/env bash

# Tenta invadir o site que o docker.yml acabou de subir, com o OWASP ZAP: primeiro
# como quem não tem conta, depois como o dono, que alcança todas as rotas.
# https://www.zaproxy.org/docs/docker/api-scan/
#
# NOTA (dez/2026): criado na revisão de segurança. Um aviso novo do ZAP ou um erro
# 500 deixam a execução vermelha. O que ele aponta e está certo assim fica no
# rules.tsv, com o porquê; o que ele manda em cada campo, no examples.json.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

if [[ "${CI:-}" != true ]]; then
    echo "❌ Só no CI: o ataque cria, bloqueia e apaga contas"
    exit 1
fi

SITE=http://localhost
WORK=reports/zap
PASSWORD=only-for-this-run-7a1c
COMPOSE=(docker compose --env-file .env.prod.local)
failed=0

post() {
    curl -fsS -H 'Content-Type: application/json' -d "$2" "$SITE$1"
}

account() {
    printf '{"email":"%s","password":"%s","agreeTerms":true}' "$1" "$PASSWORD"
}

sql() {
    "${COMPOSE[@]}" exec -T database psql -U streamvibe streamvibe_prod -At -c "$1"
}

scan() {
    local who=$1 options=$2 status=0

    echo ""
    echo "🔎 $who"
    docker run --rm --network host -v "$PWD/$WORK:/zap/wrk" ghcr.io/zaproxy/zaproxy:stable \
        zap-api-scan.py -t openapi.json -f openapi -O "$SITE" -P 8090 -T 30 -c rules.tsv -r "$who.html" -z "$options" \
        > "$WORK/$who.log" 2>&1 || status=$?

    if (( status == 0 )) && grep -E '^FAIL-NEW: [0-9]' "$WORK/$who.log"; then
        echo "✅ $who"
        return
    fi

    echo "❌ $who"
    failed=1
    # o que ele apontou; sem nada apontado, ele nem chegou ao fim
    grep -E -A 6 '^(WARN|FAIL)-NEW: [^0-9]' "$WORK/$who.log" || tail -n 40 "$WORK/$who.log"
}

mkdir -p "$WORK"
# o ZAP escreve com outro usuário
chmod 777 "$WORK"
cp .github/zap/rules.tsv "$WORK"

# Em produção os limites do nginx param um ataque logo no começo. Aqui a API tem de
# aguentar sem eles.
sed -i -E 's#rate=[0-9]+r/s#rate=9999r/s#' docker/nginx/nginx.conf
sed -i -E 's#burst=[0-9]+#burst=9999#' docker/nginx/site.conf
# E o login vale 15 minutos: menos do que o ataque como dono leva.
"${COMPOSE[@]}" exec -T -u root app sed -i 's/token_ttl: 900/token_ttl: 7200/' config/packages/lexik_jwt_authentication.yaml
"${COMPOSE[@]}" restart app
"${COMPOSE[@]}" up -d --force-recreate --wait --wait-timeout 180 nginx

# o dono, e a conta que ele vai administrar
post /en/api/register "$(account owner@example.com)" > /dev/null
post /en/api/register "$(account victim@example.com)" > /dev/null
sql "UPDATE \"user\" SET is_verified = true"
sql "UPDATE \"user\" SET roles = '[\"ROLE_OWNER\"]' WHERE email = 'owner@example.com'"
victim="$(sql "SELECT id FROM \"user\" WHERE email = 'victim@example.com'")"
token="$(post /api/login_check "$(account owner@example.com)" | jq -r .token)"
echo "::add-mask::$token"

# a documentação da API diz ao ZAP o que atacar
curl -fsS "$SITE/en/api/docs.jsonopenapi?spec_version=3.0.0" \
    | jq --argjson victim "$victim" --slurpfile examples .github/zap/examples.json -f .github/zap/examples.jq \
    > "$WORK/openapi.json"

scan nobody ""
scan owner "$(printf -- "-config 'replacer.full_list(0).%s' " description=owner enabled=true matchtype=REQ_HEADER matchstr=Authorization regex=false "replacement=Bearer $token")"

echo ""

if curl -fsS -o /dev/null -H "Authorization: Bearer $token" "$SITE/en/api/me"; then
    echo "✅ O login do dono valeu até o fim"
else
    echo "❌ O login do dono acabou antes do ataque"
    failed=1
fi

# Os 502 são do TMDB, que aqui não tem chave. Um 500 é sempre um erro da API.
"${COMPOSE[@]}" logs --no-log-prefix nginx > "$WORK/nginx.log"
requests="$(grep -cE '^[^"]*"[^"]*" [1-5][0-9]{2} ' "$WORK/nginx.log" || true)"
{ grep -oE '^[^"]*"[^"]*" 500 ' "$WORK/nginx.log" || true; } | cut -d '"' -f 2 | sort | uniq -c | sort -rn > "$WORK/500.log"

if [[ -s "$WORK/500.log" ]]; then
    echo "❌ Estes pedidos causaram um erro 500"
    head -n 30 "$WORK/500.log"
    failed=1
elif (( requests < 1000 )); then
    echo "❌ Só $requests pedidos chegaram ao site: o ataque não aconteceu"
    failed=1
else
    echo "✅ Nenhum erro 500 em $requests pedidos"
fi

exit "$failed"
