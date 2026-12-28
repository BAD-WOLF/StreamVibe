<?php

declare(strict_types = 1);

namespace App\Domain\Setting\Service;

use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingGroup;
use App\Domain\Setting\ValueObject\SettingType;

/**
 * As variáveis de ambiente que o painel de configurações do owner mostra,
 * na ordem em que aparecem, e quais ele pode sobrescrever no banco.
 *
 * O painel mostra também o resto do que os arquivos .env e o cofre definem
 * (unknown()): só leitura e com o valor escondido — uma variável que o
 * catálogo não conhece pode ser um segredo.
 *
 * Sobrescrevíveis — quem lê usa %env(setting:NOME)% (o
 * SettingEnvVarProcessor procura o override antes do ambiente):
 *
 * - FRONTEND_UI_DOMAIN: o endereço do front nos links dos emails
 *   (EmailVerifier e os templates Twig);
 * - CORS_ALLOW_ORIGIN: as origens que podem chamar a API (nelmio_cors);
 * - JWT_REFRESH_COOKIE_SECURE: o cookie da sessão só em HTTPS (gesdinet);
 * - MAILER_DSN e TMDB_TOKEN: o envio de email e a chave do TMDB;
 * - MOVIE_CACHE_SECONDS: por quanto tempo o Redis guarda as respostas do TMDB
 *   (0 = não guarda). No máximo uma hora: os filmes mudam lá;
 * - LOG_LEVEL: o nível mínimo do arquivo de log. Este não passa pelo
 *   processor: o logger existe antes do banco (a conexão registra as
 *   consultas nele). O override entra no começo de cada requisição
 *   (LogLevelOverrideListener); o padrão é o app.log.level (info em dev e
 *   test, warning em prod), e os comandos do console usam o do ambiente;
 * - FRONT_*: a configuração do front, que ele busca em
 *   GET /{_locale}/api/settings/front quando abre — o endereço da API
 *   (vazio = o do build), os hosts que o servidor de dev do Vite aceita
 *   (* = qualquer um), as origens que a CSP libera além das da própria
 *   API e o Sentry do front (vazio = desligado). Nenhuma é segredo: chegam
 *   ao navegador de quem abre o site.
 *
 * Só leitura — aparecem com as fontes, mas não vêm do banco:
 *
 * - APP_ENV, DATABASE_URL: o banco não pode guardar o que ele mesmo
 *   precisa para abrir;
 * - APP_SECRET: é a chave que cifra os overrides;
 * - JWT_SECRET_KEY, JWT_PUBLIC_KEY, JWT_PASSPHRASE: o par de chaves tem
 *   painel próprio;
 * - REDIS_URL: o endereço do Redis do stack; quem não quer o Redis desliga no
 *   MOVIE_CACHE_SECONDS;
 * - SENTRY_DSN: o Sentry nasce antes da conexão com o banco (ele
 *   acompanha as consultas) e tem que funcionar justamente quando o banco
 *   cai.
 *
 * Segredos (secret): o valor nunca sai da API. São os mesmos que o
 * SecretMasker esconde nos textos do painel do sistema
 * (config/services.yaml).
 *
 * Uma variável nova entra aqui, no .env (o padrão) e, se for
 * sobrescrevível, no lugar que a lê.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SettingCatalog
{
    public const array LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    /**
     * Nada, um minuto, cinco, quinze e uma hora.
     */
    public const array MOVIE_CACHE_SECONDS = ['0', '60', '300', '900', '3600'];

    /**
     * @return list<\App\Domain\Setting\ValueObject\SettingDefinition>
     */
    public function all(): array
    {
        return [
            new SettingDefinition('APP_ENV', SettingGroup::Application, SettingType::Choice, choices: ['dev', 'test', 'prod']),
            new SettingDefinition('FRONTEND_UI_DOMAIN', SettingGroup::Application, SettingType::Url, overridable: true),
            new SettingDefinition('DATABASE_URL', SettingGroup::Application, SettingType::Dsn, secret: true),
            new SettingDefinition('APP_SECRET', SettingGroup::Security, SettingType::Text, secret: true),
            new SettingDefinition('CORS_ALLOW_ORIGIN', SettingGroup::Security, SettingType::Regex, overridable: true),
            new SettingDefinition('JWT_REFRESH_COOKIE_SECURE', SettingGroup::Security, SettingType::Boolean, overridable: true),
            new SettingDefinition('JWT_SECRET_KEY', SettingGroup::Security, SettingType::Text),
            new SettingDefinition('JWT_PUBLIC_KEY', SettingGroup::Security, SettingType::Text),
            new SettingDefinition('JWT_PASSPHRASE', SettingGroup::Security, SettingType::Text, secret: true),
            new SettingDefinition('MAILER_DSN', SettingGroup::Email, SettingType::Dsn, secret: true, overridable: true),
            new SettingDefinition('TMDB_TOKEN', SettingGroup::Integrations, SettingType::Text, secret: true, overridable: true),
            new SettingDefinition('MOVIE_CACHE_SECONDS', SettingGroup::Integrations, SettingType::Choice, overridable: true, choices: self::MOVIE_CACHE_SECONDS),
            new SettingDefinition('REDIS_URL', SettingGroup::Integrations, SettingType::Dsn, secret: true),
            new SettingDefinition('SENTRY_DSN', SettingGroup::Integrations, SettingType::Dsn, secret: true, allowsEmpty: true),
            new SettingDefinition('LOG_LEVEL', SettingGroup::Logging, SettingType::Choice, overridable: true, choices: self::LOG_LEVELS),
            new SettingDefinition('FRONT_API_URL', SettingGroup::Front, SettingType::Url, overridable: true, allowsEmpty: true),
            new SettingDefinition('FRONT_ALLOWED_HOSTS', SettingGroup::Front, SettingType::HostList, overridable: true),
            new SettingDefinition('FRONT_CSP_CONNECT_SRC', SettingGroup::Front, SettingType::OriginList, overridable: true, allowsEmpty: true),
            new SettingDefinition('FRONT_CSP_IMG_SRC', SettingGroup::Front, SettingType::OriginList, overridable: true, allowsEmpty: true),
            new SettingDefinition('FRONT_CSP_FRAME_SRC', SettingGroup::Front, SettingType::OriginList, overridable: true, allowsEmpty: true),
            new SettingDefinition('FRONT_SENTRY_DSN', SettingGroup::Front, SettingType::SentryDsn, overridable: true, allowsEmpty: true),
        ];
    }

    /**
     * @param string $name
     *
     * @return \App\Domain\Setting\ValueObject\SettingDefinition|null
     */
    public function find(string $name): ?SettingDefinition
    {
        foreach ($this->all() as $definition) {
            if ($definition->name === $name) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * Uma variável do ambiente que o catálogo não conhece (uma que alguém pôs
     * no .env, KERNEL_CLASS no ambiente de teste): no grupo Other, só leitura
     * e tratada como segredo — não dá para saber se ela é um.
     *
     * @param string $name
     *
     * @return \App\Domain\Setting\ValueObject\SettingDefinition
     */
    public function unknown(string $name): SettingDefinition
    {
        return new SettingDefinition($name, SettingGroup::Other, SettingType::Text, secret: true);
    }

    /**
     * As de um grupo, na ordem do painel.
     *
     * @param \App\Domain\Setting\ValueObject\SettingGroup $group
     *
     * @return list<\App\Domain\Setting\ValueObject\SettingDefinition>
     */
    public function inGroup(SettingGroup $group): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(SettingDefinition $definition): bool => $definition->group === $group,
        ));
    }
}
