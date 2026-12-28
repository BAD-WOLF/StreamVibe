<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Authentication\Port\AccountEmailQueueInterface;
use App\Application\System\Port\MailServerProbeInterface;
use App\Domain\Exception\EmailDeliveryException;
use Closure;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Implementação da AccountEmailQueueInterface com o kernel.terminate, que o
 * Symfony dispara depois de entregar a resposta: em produção (PHP-FPM) quem
 * pediu já foi embora quando o email começa a sair. No servidor de dev
 * (php-cgi) a conexão espera o fim do script, e a resposta chega junto.
 *
 * Ao chegar aqui o Symfony já voltou ao idioma padrão; cada tarefa roda no
 * idioma da requisição que a deixou.
 *
 * NOTA (dez/2026): criada na revisão de segurança da fase 6.
 */
final class AfterResponseEmailQueue implements AccountEmailQueueInterface, ResetInterface
{
    /**
     * @var list<array{locale: string, send: Closure(): void}>
     */
    private array $pending = [];

    /**
     * @param \App\Application\System\Port\MailServerProbeInterface $mailServer
     * @param \Symfony\Component\Translation\LocaleSwitcher         $localeSwitcher
     * @param \Psr\Log\LoggerInterface                              $logger
     */
    public function __construct(
        private readonly MailServerProbeInterface $mailServer,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function ensureAvailable(): void
    {
        $status = $this->mailServer->probe();

        if ($status->reachable !== false) {
            return;
        }

        $this->logger->error('The mail server did not answer', ['error' => $status->error]);

        throw new EmailDeliveryException('The mail server did not answer');
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function sendAfterResponse(Closure $send): void
    {
        $this->pending[] = ['locale' => $this->localeSwitcher->getLocale(), 'send' => $send];
    }

    /**
     * @return void
     */
    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function onTerminate(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as ['locale' => $locale, 'send' => $send]) {
            try {
                $this->localeSwitcher->runWithLocale($locale, static function () use ($send): void {
                    $send();
                });
            } catch (EmailDeliveryException) {
                // quem manda o email já registrou a falha no log, com a conta
            }
        }
    }

    /**
     * @return void
     */
    #[\Override]
    public function reset(): void
    {
        $this->pending = [];
    }
}
