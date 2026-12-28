<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\SettingOverrideCacheInterface;
use Closure;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Throwable;

/**
 * O prefixo `setting:` das variáveis de ambiente: %env(setting:NOME)% vale
 * o override que o owner gravou no painel e, sem ele, a variável como
 * sempre (.env, cofre, servidor).
 *
 *     allow_origin: ['%env(setting:CORS_ALLOW_ORIGIN)%']
 *     secure: '%env(bool:setting:JWT_REFRESH_COOKIE_SECURE)%'
 *
 * Os overrides vêm do SettingOverrideStore, por um closure: o store (e o
 * banco, o cache, a criptografia) só nasce quando a primeira variável com
 * o prefixo é lida. Um erro ali vale como "sem override" — a configuração
 * nunca cai por causa do painel.
 *
 * O Symfony resolve cada variável uma vez por requisição (e o serviço que a
 * usa nasce com ela): um override vale da requisição seguinte em diante.
 *
 * Não serve para quem a conexão com o banco usa ao nascer (o logger, o
 * Sentry): eles ficam de fora do catálogo de sobrescrevíveis, ou recebem o
 * override depois, como o LOG_LEVEL (LogLevelOverrideListener).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SettingEnvVarProcessor implements EnvVarProcessorInterface
{
    /**
     * @param \Closure(): \App\Application\Setting\Port\SettingOverrideCacheInterface $overrides
     */
    public function __construct(
        #[AutowireServiceClosure(SettingOverrideCacheInterface::class)]
        private Closure $overrides,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function getEnv(string $prefix, string $name, Closure $getEnv): mixed
    {
        try {
            $override = ($this->overrides)()->value($name);
        } catch (Throwable) {
            $override = null;
        }

        return $override ?? $getEnv($name);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public static function getProvidedTypes(): array
    {
        return ['setting' => 'string'];
    }
}
