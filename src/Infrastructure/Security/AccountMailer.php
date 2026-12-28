<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Domain\Exception\EmailDeliveryException;
use App\Domain\User\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Manda um email do StreamVibe para a pessoa de uma conta. Se ele não sai, o
 * motivo vai para o log e quem chamou recebe a EmailDeliveryException (503).
 *
 * NOTA (dez/2026): o remetente, o envio e a tradução da falha se repetiam no
 * EmailVerifier e no PasswordResetManager.
 */
final readonly class AccountMailer
{
    /**
     * @param \Symfony\Component\Mailer\MailerInterface $mailer
     * @param \Psr\Log\LoggerInterface                  $logger
     * @param string                                    $senderAddress
     * @param string                                    $senderName
     */
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private string $senderAddress,
        private string $senderName,
    ) {
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     * @param string                       $subject  já no idioma de quem recebe
     * @param string                       $template
     * @param array<string, mixed>         $context  os valores do template
     *
     * @return void
     *
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    public function send(User $user, string $subject, string $template, array $context): void
    {
        $email = new TemplatedEmail()
            ->from(new Address($this->senderAddress, $this->senderName))
            ->to((string) $user->getEmail())
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Failed to send an account email', [
                'user_id' => $user->getId(),
                'template' => $template,
                'error' => $exception->getMessage(),
            ]);

            throw new EmailDeliveryException(
                message: 'Failed to send an account email',
                previous: $exception,
                context: ['user_id' => $user->getId()],
            );
        }
    }
}
