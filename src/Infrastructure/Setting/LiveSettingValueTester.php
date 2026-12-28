<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\SettingValueTesterInterface;
use App\Application\Shared\Port\SecretMaskerInterface;
use App\Application\System\Port\MailServerProbeInterface;
use App\Application\System\Port\MovieDatabaseProbeInterface;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingValueViolation;
use SensitiveParameter;

/**
 * Implementação da SettingValueTesterInterface com as conferências do
 * painel do sistema (GET /system/dependencies), feitas com o valor novo:
 *
 * - MAILER_DSN: o servidor de email tem de aceitar a conexão e o login. O
 *   que só dá para conferir enviando (null://, um serviço por HTTP) passa,
 *   desde que o Mailer conheça o esquema;
 * - TMDB_TOKEN: o TMDB não pode recusar a chave. Com ele fora do ar não dá
 *   para saber, e a chave passa.
 *
 * NOTA (dez/2026): criada na revisão da fase 4.
 */
final readonly class LiveSettingValueTester implements SettingValueTesterInterface
{
    /**
     * @param \App\Application\System\Port\MailServerProbeInterface    $mailServer
     * @param \App\Application\System\Port\MovieDatabaseProbeInterface $movieDatabase
     * @param \App\Application\Shared\Port\SecretMaskerInterface       $secretMasker
     * @param bool                                                    $enabled app.setting.live_test: desligado nos testes, que não saem para a rede
     */
    public function __construct(
        private MailServerProbeInterface $mailServer,
        private MovieDatabaseProbeInterface $movieDatabase,
        private SecretMaskerInterface $secretMasker,
        private bool $enabled = true,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function violation(SettingDefinition $definition, #[SensitiveParameter] string $value): ?SettingValueViolation
    {
        return match (true) {
            !$this->enabled => null,
            $definition->name === 'MAILER_DSN' => $this->mailServerViolation($value),
            $definition->name === 'TMDB_TOKEN' => $this->movieDatabaseViolation($value),
            default => null,
        };
    }

    /**
     * @param string $dsn
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    private function mailServerViolation(#[SensitiveParameter] string $dsn): ?SettingValueViolation
    {
        $status = $this->mailServer->probe($dsn);

        return $status->reachable !== false ? null : new SettingValueViolation(
            'The email server did not accept this address: {reason}',
            ['{reason}' => $this->secretMasker->mask((string) $status->error)],
        );
    }

    /**
     * @param string $token
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    private function movieDatabaseViolation(#[SensitiveParameter] string $token): ?SettingValueViolation
    {
        return in_array($this->movieDatabase->probe($token)->statusCode, [401, 403], true)
            ? new SettingValueViolation('TMDB did not accept this key')
            : null;
    }
}
