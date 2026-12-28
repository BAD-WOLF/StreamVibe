# NOTA (out/2026): imagem de produção (compose.prod.yaml). Antes ela:
# - não buildava: "docker-php-ext-install intl" falha sem libicu-dev, e o
#   composer.json exige ext-gd, que não era instalada;
# - instalava as dependências de dev: o build-arg COMPOSER_NO_DEV do
#   compose.prod.yaml não tinha ARG aqui e era ignorado;
# - rodava os scripts do Composer antes de copiar o código (bin/console
#   ainda não existia) e o cghooks, que é dependência de dev;
# - subia o servidor de desenvolvimento do Symfony CLI na porta 8000, mas o
#   nginx (docker/nginx/default.conf) manda o PHP por FastCGI para
#   app:9000 — nenhuma requisição chegava ao Symfony.
# Agora é PHP-FPM na 9000, como o nginx espera, sem dependências de dev.
FROM php:8.4-fpm AS app

WORKDIR /app

# NOTA (dez/2026): zip e o WebP do gd entraram com as personagens que o owner
# envia num zip; o tamanho que o PHP aceita está em docker/php/uploads.ini.
# Install system dependencies and PHP extensions (intl and gd are required
# by composer.json; libfcgi-bin brings cgi-fcgi, used by the healthcheck)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libicu-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    libfcgi-bin \
    dos2unix \
    unzip \
    curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_pgsql intl gd zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear /var/lib/apt/lists/*

COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/zz-uploads.ini
COPY docker/php/security.ini /usr/local/etc/php/conf.d/zz-security.ini
COPY docker/php/security-prod.ini /usr/local/etc/php/conf.d/zz-security-prod.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

# Copy composer from official image
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Production image: no dev dependencies (Composer reads COMPOSER_NO_DEV),
# and console commands run in the prod environment even without compose
ARG COMPOSER_NO_DEV=1
ENV APP_ENV=prod \
    APP_DEBUG=0

# Copy patches to be applied by cweagans/composer-patches
COPY patches/ patches/

# Copy composer files first for better caching
COPY composer.json composer.lock symfony.lock ./

# Install dependencies (scripts need bin/console and dev tools, which are
# not here yet; the autoloader is generated after the code is copied)
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

# NOTA (dez/2026): pasta por pasta, no lugar do "COPY . .". Um arquivo que
# aparecer na raiz do projeto (uma cópia do banco, um .env de outra máquina) não
# entra na imagem sem alguém pedir; uma pasta nova de que a API precise entra aqui.
# Copy application code
COPY .env ./
COPY bin/ bin/
COPY config/ config/
COPY docker/scripts/entrypoint.sh docker/scripts/
COPY migrations/ migrations/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY translations/ translations/

# NOTA (dez/2026): a API não roda mais como root. Ela só escreve em var/ (cache,
# logs, personagens, cópias das chaves), em config/jwt (as chaves do login) e em
# public/bundles (os arquivos da página de documentação, que o nginx serve), as três
# do www-data: quem achar uma falha nela não consegue mudar o código. Os volumes de
# produção nascem com o dono que está aqui.
# Optimized autoloader with the application classes + script permissions
RUN composer dump-autoload --optimize \
    && chmod +x /app/docker/scripts/entrypoint.sh \
    && mkdir -p var/characters config/jwt public/bundles \
    && chown -R www-data:www-data var config/jwt public/bundles

USER www-data

EXPOSE 9000

ENTRYPOINT ["/app/docker/scripts/entrypoint.sh"]
CMD ["php-fpm"]
