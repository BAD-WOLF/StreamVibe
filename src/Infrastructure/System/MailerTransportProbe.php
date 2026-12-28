<?php

declare(strict_types = 1);

namespace App\Infrastructure\System;

use App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus;
use App\Application\System\Port\MailServerProbeInterface;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\ExceptionInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * Implementação da MailServerProbeInterface com o Mailer do Symfony: monta
 * um transporte novo com o mesmo MAILER_DSN, abre a conversa (conexão,
 * STARTTLS e login) e a encerra com QUIT.
 *
 * O transporte é outro, e não o dos emails, para o limite de tempo daqui
 * não valer no envio.
 *
 * NOTA (dez/2026): criada na revisão da fase 3.
 */
final readonly class MailerTransportProbe implements MailServerProbeInterface
{
    /**
     * Limite (segundos) de cada espera pelo servidor.
     */
    private const float TIMEOUT = 5.0;

    /**
     * @param \Symfony\Component\Mailer\Transport $transports a fábrica de transportes do Mailer
     * @param string                              $dsn        o MAILER_DSN que vale agora
     */
    public function __construct(
        private Transport $transports,
        #[SensitiveParameter]
        private string $dsn,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @psalm-suppress InternalMethod o DSN do Mailer não tem uma opção para o tempo de espera
     */
    #[\Override]
    public function probe(#[SensitiveParameter] ?string $dsn = null): MailServerStatus
    {
        try {
            $transport = $this->transports->fromString($dsn ?? $this->dsn);
        } catch (ExceptionInterface $exception) {
            return new MailServerStatus(transport: null, reachable: false, latencyMs: null, error: $exception->getMessage());
        }

        $stream = $transport instanceof SmtpTransport ? $transport->getStream() : null;

        // sem um servidor SMTP, só dá para saber enviando
        if (!$transport instanceof SmtpTransport || !$stream instanceof SocketStream) {
            return new MailServerStatus(transport: (string) $transport, reachable: null, latencyMs: null, error: null);
        }

        $stream->setTimeout(self::TIMEOUT);
        $started = hrtime(true);

        try {
            $transport->start();
        } catch (ExceptionInterface $exception) {
            return new MailServerStatus(transport: (string) $transport, reachable: false, latencyMs: null, error: $exception->getMessage());
        }

        $latency = round((hrtime(true) - $started) / 1_000_000, 2);
        $transport->stop();

        return new MailServerStatus(transport: (string) $transport, reachable: true, latencyMs: $latency, error: null);
    }
}
