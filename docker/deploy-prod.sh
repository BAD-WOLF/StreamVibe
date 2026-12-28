#!/usr/bin/env bash

# StreamVibe Production Deployment Script
# This script provides convenient commands for Docker production deployment

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
PURPLE='\033[0;35m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    local status=$1
    local message=$2
    case $status in
        "SUCCESS")
            echo -e "${GREEN}✅ $message${NC}"
            ;;
        "WARNING")
            echo -e "${YELLOW}⚠️  $message${NC}"
            ;;
        "ERROR")
            echo -e "${RED}❌ $message${NC}"
            ;;
        "INFO")
            echo -e "${BLUE}ℹ️  $message${NC}"
            ;;
        "HEADER")
            echo -e "${PURPLE}🚀 $message${NC}"
            ;;
        "STEP")
            echo -e "${CYAN}📋 $message${NC}"
            ;;
    esac
}

# Function to check if Docker is running
check_docker() {
    if ! docker info > /dev/null 2>&1; then
        print_status "ERROR" "Docker is not running. Please start Docker first."
        exit 1
    fi
    print_status "SUCCESS" "Docker is running"
}

# Function to check if docker-compose is available
check_compose() {
    if ! command -v docker-compose > /dev/null 2>&1 && ! docker compose version > /dev/null 2>&1; then
        print_status "ERROR" "Docker Compose is not available."
        exit 1
    fi
    print_status "SUCCESS" "Docker Compose is available"
}

# The value of a variable: like in Docker Compose, the terminal wins over the file
value_of() {
    local name=$1
    if [[ -n "${!name:-}" ]]; then
        echo "${!name}"
    else
        sed -n "s/^${name}=//p" "$ENV_FILE" | tail -n 1 | tr -d "\"'"
    fi
}

# Function to check environment variables
check_env() {
    local missing_vars=()
    local name

    # JWT_PASSPHRASE: sem ela, a chave do login nasceria com a frase do .env, que é pública
    for name in APP_DOMAIN APP_SECRET POSTGRES_PASSWORD JWT_PASSPHRASE; do
        if [[ -z "$(value_of "$name")" ]]; then
            missing_vars+=("$name")
        fi
    done

    # a senha entra no meio de um endereço (DATABASE_URL), onde @, /, # e % mudam o sentido
    if [[ -n "$(value_of POSTGRES_PASSWORD)" && ! "$(value_of POSTGRES_PASSWORD)" =~ ^[A-Za-z0-9._~-]+$ ]]; then
        print_status "ERROR" "Use only letters, numbers and . _ ~ - in POSTGRES_PASSWORD (openssl rand -hex 32 makes a good one)"
        exit 1
    fi

    if [[ -z "$(value_of TMDB_TOKEN)" ]]; then
        print_status "WARNING" "TMDB_TOKEN not set - movie functionality will be limited"
    fi

    # NOTA (dez/2026): sem ele os emails (confirmação da conta, troca de senha) ficam
    # no Mailpit do próprio stack, que não entrega para ninguém.
    if [[ -z "$(value_of MAILER_DSN)" ]]; then
        print_status "WARNING" "MAILER_DSN not set - no email leaves the server"
    fi

    # NOTA (out/2026): a chave do cofre de produção não vai mais na imagem
    # (.dockerignore). Sem esta variável, segredos que só existem no cofre
    # (config/secrets/prod) não são lidos.
    if [[ -z "$(value_of SYMFONY_DECRYPTION_SECRET)" ]]; then
        print_status "WARNING" "SYMFONY_DECRYPTION_SECRET not set - secrets from config/secrets/prod will not be readable"
    fi

    if [[ ${#missing_vars[@]} -gt 0 ]]; then
        print_status "ERROR" "Missing required environment variables:"
        for var in "${missing_vars[@]}"; do
            echo "  - $var"
        done
        print_status "INFO" "Please set these variables in .env.prod.local or export them"
        exit 1
    fi

    print_status "SUCCESS" "Environment variables validated"
}

# Function to backup database
# NOTA (dez/2026): só quem fez a cópia a lê (ela tem os emails e as senhas cifradas), e
# uma que para no meio não fica com cara de boa.
backup_database() {
    local backup_file
    backup_file="./backups/backup_$(date +%Y%m%d_%H%M%S).sql"
    print_status "STEP" "Creating database backup: $backup_file"

    if ! $COMPOSE_CMD ps --services --filter "status=running" | grep -qx "database"; then
        print_status "WARNING" "Database container not running - skipping backup"
        return
    fi

    if (umask 077 && $COMPOSE_CMD exec -T database pg_dump -U "${POSTGRES_USER:-streamvibe}" "${POSTGRES_DB:-streamvibe_prod}" > "$backup_file.part"); then
        mv "$backup_file.part" "$backup_file"
        print_status "SUCCESS" "Database backup created: $backup_file"
    else
        rm -f "$backup_file.part"
        print_status "ERROR" "The database backup failed, so nothing else was done"
        exit 1
    fi
}

# Function to download the images that are not built here
# NOTA (dez/2026): sem isto, o nginx, o Postgres e o Redis ficavam para sempre na versão
# do primeiro deploy, sem as correções de segurança. As de base da API e do front vêm
# com o --pull do build.
fetch_images() {
    print_status "STEP" "Getting the new versions of nginx, PostgreSQL and Redis..."
    $COMPOSE_CMD pull --quiet
}

# Function to get the front, which is a submodule
fetch_front() {
    if [[ ! -f assets/react/docker/Dockerfile ]]; then
        print_status "STEP" "Getting the front (assets/react)..."
        git submodule update --init assets/react
    fi
}

# Function to show usage
show_usage() {
    echo -e "${PURPLE}StreamVibe Production Deployment Script${NC}"
    echo ""
    echo "Usage: $0 [COMMAND]"
    echo ""
    echo "Commands:"
    echo "  deploy       Deploy to production (build + up)"
    echo "  up           Start all production services"
    echo "  down         Stop all services gracefully"
    echo "  restart      Restart all services"
    echo "  build        Build the API and the front for production"
    echo "  rebuild      Force rebuild of the API and the front"
    echo "  logs         Show logs from all services"
    echo "  logs-app     Show logs from app service only"
    echo "  logs-nginx   Show logs from nginx service"
    echo "  status       Show status of all services"
    echo "  health       Run comprehensive health checks"
    echo "  backup       Create database backup"
    echo "  restore      Restore database from backup"
    echo "  migrate      Run database migrations"
    echo "  update       Update application (backup + new images + rebuild + migrate)"
    echo "  rollback     Bring the latest database backup back (not the code)"
    echo "  monitoring   Show resource usage"
    echo "  security     Show the open ports and the known flaws of the packages"
    echo "  ssl          Show the HTTPS certificate"
    echo "  cleanup      Delete the old images and the build cache that nothing uses"
    echo ""
    echo "Examples:"
    echo "  $0 deploy           # Full production deployment"
    echo "  $0 update           # Update with backup and migrations"
    echo "  $0 backup           # Create database backup"
    echo ""
    echo "Environment Variables Required (exported, or in .env.prod.local):"
    echo "  APP_DOMAIN          # Address of the site, without https:// (streamvibe.example.com)"
    echo "  POSTGRES_PASSWORD   # Database password"
    echo "  APP_SECRET          # Symfony app secret"
    echo "  JWT_PASSPHRASE      # Passphrase of the login keys (set it before the first deploy)"
    echo "  TMDB_TOKEN          # TMDB API token (optional)"
    echo "  MAILER_DSN          # Server that sends the emails (optional)"
    echo "  SYMFONY_DECRYPTION_SECRET # base64 of the prod vault decryption key"
}

# Get the directory of this script
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"

cd "$PROJECT_DIR" || exit 1

# Check prerequisites
check_docker
check_compose

# NOTA (dez/2026): as variáveis de produção vêm do terminal ou do .env.prod.local
# (fora do git). Sem o --env-file o Docker Compose lê o .env, que é o de dev, e o
# servidor de email dele não existe aqui.
ENV_FILE=/dev/null
if [[ -f .env.prod.local ]]; then
    ENV_FILE=.env.prod.local
fi

# the ones that this script uses too
for name in POSTGRES_USER POSTGRES_DB NGINX_HTTP_PORT NGINX_HTTPS_PORT; do
    printf -v "$name" '%s' "$(value_of "$name")"
done

# Determine compose command
export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yaml}"
if command -v docker-compose > /dev/null 2>&1; then
    COMPOSE_CMD="docker-compose --env-file $ENV_FILE"
else
    COMPOSE_CMD="docker compose --env-file $ENV_FILE"
fi

# Create backup directory if it doesn't exist
mkdir -p ./backups

# Main command handler
case "${1:-}" in
    "deploy")
        print_status "HEADER" "Deploying StreamVibe to Production"
        check_env

        print_status "STEP" "Creating backup..."
        backup_database

        fetch_images
        print_status "STEP" "Building the API and the front..."
        fetch_front
        $COMPOSE_CMD build --pull

        # NOTA (dez/2026): o --wait espera os testes de saúde de cada um, no lugar
        # de dois "sleep". As migrations quem roda é o entrypoint da API.
        print_status "STEP" "Starting services..."
        $COMPOSE_CMD up -d --wait --wait-timeout 300

        print_status "STEP" "Running health checks..."
        # NOTA (out/2026): era http://localhost:8000/api/images/sizes — sem o
        # locale a rota não existe, ela exige JWT, e o app (PHP-FPM) não tem
        # mais porta no host. O /health passa por nginx + FPM + Symfony.
        if curl -f -s "http://localhost:${NGINX_HTTP_PORT:-80}/health" > /dev/null; then
            print_status "SUCCESS" "Production deployment completed successfully!"
            print_status "INFO" "Application: https://$(value_of APP_DOMAIN)"
            print_status "INFO" "API Health: https://$(value_of APP_DOMAIN)/health"
        else
            print_status "ERROR" "Health check failed - please check logs"
            exit 1
        fi
        ;;

    "up")
        print_status "HEADER" "Starting StreamVibe Production Services"
        check_env
        fetch_front
        $COMPOSE_CMD up -d
        print_status "SUCCESS" "Production services started"
        print_status "INFO" "Application: https://$(value_of APP_DOMAIN)"
        ;;

    "down")
        print_status "HEADER" "Stopping StreamVibe Production Services"
        print_status "STEP" "Gracefully stopping services..."
        $COMPOSE_CMD down --timeout 30
        print_status "SUCCESS" "Production services stopped"
        ;;

    "restart")
        print_status "HEADER" "Restarting StreamVibe Production Services"
        $COMPOSE_CMD down --timeout 30
        $COMPOSE_CMD up -d
        print_status "SUCCESS" "Production services restarted"
        ;;

    "build")
        print_status "HEADER" "Building StreamVibe Application for Production"
        check_env
        fetch_front
        $COMPOSE_CMD build
        print_status "SUCCESS" "Production build completed"
        ;;

    "rebuild")
        print_status "HEADER" "Force Rebuilding StreamVibe Application"
        check_env
        fetch_front
        $COMPOSE_CMD build --pull --no-cache
        print_status "SUCCESS" "Production rebuild completed"
        ;;

    "logs")
        print_status "HEADER" "Showing All Production Service Logs"
        $COMPOSE_CMD logs -f --tail=100
        ;;

    "logs-app")
        print_status "HEADER" "Showing Application Logs"
        $COMPOSE_CMD logs -f --tail=100 app
        ;;

    "logs-nginx")
        print_status "HEADER" "Showing Nginx Logs"
        $COMPOSE_CMD logs -f --tail=100 nginx
        ;;

    "status")
        print_status "HEADER" "Production Service Status"
        $COMPOSE_CMD ps
        echo ""
        docker stats --no-stream --format "table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}\t{{.NetIO}}\t{{.BlockIO}}"
        ;;

    "health")
        print_status "HEADER" "Running Comprehensive Health Checks"

        # Check services
        services=("app" "front" "database" "redis" "nginx" "mailer")
        for service in "${services[@]}"; do
            if $COMPOSE_CMD ps --services --filter "status=running" | grep -q "$service"; then
                print_status "SUCCESS" "$service service is running"
            else
                print_status "ERROR" "$service service is not running"
            fi
        done

        # Check endpoints
        # NOTA (out/2026): o separador era ":", que também aparece na URL —
        # o cut devolvia só "http" e as duas verificações sempre falhavam.
        # Agora é "|". A segunda URL era /api/images/sizes (sem locale e com
        # JWT); o documento OpenAPI é público e passa pelo API Platform.
        endpoints=(
            "http://localhost:${NGINX_HTTP_PORT:-80}/health|Health endpoint"
            "http://localhost:${NGINX_HTTP_PORT:-80}/en/api/docs.jsonopenapi|API endpoint"
            "http://localhost:${NGINX_HTTP_PORT:-80}/en/auth|Front"
        )

        for endpoint in "${endpoints[@]}"; do
            url="${endpoint%%|*}"
            desc="${endpoint#*|}"

            if curl -f -s --max-time 10 "$url" > /dev/null; then
                print_status "SUCCESS" "$desc is responding"
            else
                print_status "ERROR" "$desc is not responding"
            fi
        done

        # Check database connectivity
        if $COMPOSE_CMD exec -T database pg_isready -U ${POSTGRES_USER:-streamvibe} > /dev/null 2>&1; then
            print_status "SUCCESS" "Database is accepting connections"
        else
            print_status "ERROR" "Database is not accepting connections"
        fi
        ;;

    "backup")
        print_status "HEADER" "Creating Production Database Backup"
        backup_database
        ;;

    "restore")
        if [[ -z "${2:-}" ]]; then
            print_status "ERROR" "Please specify backup file: $0 restore <backup_file>"
            exit 1
        fi

        backup_file="$2"
        if [[ ! -f "$backup_file" ]]; then
            print_status "ERROR" "Backup file not found: $backup_file"
            exit 1
        fi
        # a última linha do pg_dump: sem ela, a cópia parou no meio
        if ! tail -n 10 "$backup_file" | grep -q "PostgreSQL database dump complete"; then
            print_status "ERROR" "This backup is not complete: $backup_file"
            exit 1
        fi

        print_status "HEADER" "Restoring Database from Backup"
        print_status "WARNING" "This will overwrite the current database"
        read -p "Are you sure? (y/N): " -n 1 -r
        echo
        if [[ $REPLY =~ ^[Yy]$ ]]; then
            # a de agora, para poder desfazer
            backup_database

            # NOTA (dez/2026): a cópia cria as tabelas. Num banco que já as tem, cada comando
            # falhava, nada voltava, e no fim aparecia "restored". Agora o banco é refeito numa
            # transação só: ou volta inteiro, ou fica como está.
            print_status "STEP" "Restoring from: $backup_file"
            if ! { echo 'SET client_min_messages = warning; DROP SCHEMA public CASCADE; CREATE SCHEMA public;' && cat "$backup_file"; } \
                | $COMPOSE_CMD exec -T database psql --quiet --single-transaction --set ON_ERROR_STOP=1 --output /dev/null \
                    -U "${POSTGRES_USER:-streamvibe}" -d "${POSTGRES_DB:-streamvibe_prod}"; then
                print_status "ERROR" "The backup could not be restored: the database is as it was"
                exit 1
            fi

            # uma cópia de antes de um update não tem as migrations dele
            if $COMPOSE_CMD ps --services --filter "status=running" | grep -qx "app"; then
                $COMPOSE_CMD exec -T app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
            fi
            print_status "SUCCESS" "Database restored from backup"
        else
            print_status "INFO" "Restore cancelled"
        fi
        ;;

    "migrate")
        print_status "HEADER" "Running Production Database Migrations"
        $COMPOSE_CMD exec app php bin/console doctrine:migrations:migrate --no-interaction
        print_status "SUCCESS" "Migrations completed"
        ;;

    "update")
        print_status "HEADER" "Updating Production Application"
        check_env

        print_status "STEP" "Creating backup..."
        backup_database

        fetch_images
        print_status "STEP" "Rebuilding the API and the front..."
        fetch_front
        $COMPOSE_CMD build --pull --no-cache

        # as migrations e o cache são do entrypoint da API
        print_status "STEP" "Restarting services..."
        $COMPOSE_CMD up -d --wait --wait-timeout 300

        print_status "SUCCESS" "Production update completed"
        ;;

    "rollback")
        # só o banco: o código volta com o git checkout da versão anterior e um deploy
        latest_backup="$(find ./backups -name '*.sql' -printf '%T@ %p\n' | sort -rn | head -n 1 | cut -d ' ' -f 2-)"
        if [[ -z "$latest_backup" ]]; then
            print_status "ERROR" "No backup files found"
            exit 1
        fi

        exec "$SCRIPT_DIR/deploy-prod.sh" restore "$latest_backup"
        ;;

    "monitoring")
        print_status "HEADER" "Production Resource Monitoring"
        echo ""
        print_status "INFO" "Container Resource Usage:"
        docker stats --no-stream --format "table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}\t{{.NetIO}}\t{{.BlockIO}}"

        echo ""
        print_status "INFO" "Disk Usage:"
        df -h

        echo ""
        print_status "INFO" "Service Uptime:"
        $COMPOSE_CMD ps --format "table {{.Name}}\t{{.Status}}\t{{.Ports}}"
        ;;

    "security")
        print_status "HEADER" "Running Security Checks"

        # NOTA (dez/2026): isto rodava uma imagem de outra pessoa, na versão que estivesse no
        # ar, com o controle do Docker inteiro (que é o da máquina).
        print_status "STEP" "Ports open to the outside (only nginx should have any)..."
        $COMPOSE_CMD ps

        print_status "STEP" "Known flaws of the packages of the API..."
        $COMPOSE_CMD exec -T app composer audit --locked --no-dev
        print_status "SUCCESS" "Security check completed"
        ;;

    "ssl")
        print_status "HEADER" "HTTPS Certificate"
        domain="$(value_of APP_DOMAIN)"
        print_status "INFO" "nginx asks Let's Encrypt for it and renews it by itself (docker/nginx/letsencrypt.conf)"

        if certificate="$(openssl s_client -connect "localhost:${NGINX_HTTPS_PORT:-443}" -servername "$domain" < /dev/null 2> /dev/null | openssl x509 -noout -issuer -enddate 2> /dev/null)"; then
            print_status "SUCCESS" "$domain has a certificate"
            echo "$certificate"
        else
            print_status "ERROR" "No certificate yet. ${domain:-APP_DOMAIN} has to point to this server, with the port 80 open to the internet"
            $COMPOSE_CMD logs nginx | grep -i acme | tail -n 5 || true
        fi
        ;;

    "cleanup")
        print_status "HEADER" "Cleaning Up Docker Resources"
        print_status "WARNING" "This deletes the images without a name (the old versions) and the build cache that nothing uses"
        read -p "Proceed with cleanup? (y/N): " -n 1 -r
        echo
        if [[ $REPLY =~ ^[Yy]$ ]]; then
            # NOTA (dez/2026): era o "docker system prune -a", que apaga também os contêineres
            # parados e as imagens dos outros projetos da máquina.
            docker image prune -f
            docker builder prune -f
            print_status "SUCCESS" "Cleanup completed"
        else
            print_status "INFO" "Cleanup cancelled"
        fi
        ;;

    "help"|"-h"|"--help"|"")
        show_usage
        ;;

    *)
        print_status "ERROR" "Unknown command: $1"
        echo ""
        show_usage
        exit 1
        ;;
esac
