<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Exception\EmailDeliveryException;
use App\Domain\User\Entity\User;
use App\Infrastructure\Security\AccountMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;

/**
 * AccountMailer: o remetente e o destinatário de todo email de conta, e o que
 * acontece quando ele não sai.
 *
 * NOTA (dez/2026): criado com a classe.
 */
final class AccountMailerTest extends TestCase
{
    public function testTheEmailGoesFromTheApplicationToTheOwnerOfTheAccount(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->with(self::callback(
            static fn (TemplatedEmail $email): bool => $email->getFrom()[0]->toString() === '"StreamVibe" <noreply@example.com>'
                && $email->getTo()[0]->getAddress() === 'ana@example.com'
                && $email->getSubject() === 'Hello'
                && $email->getHtmlTemplate() === 'some/template.html.twig'
                && $email->getContext() === ['url' => 'https://app.example.com'],
        ));

        new AccountMailer($mailer, new NullLogger(), 'noreply@example.com', 'StreamVibe')
            ->send($this->ana(), 'Hello', 'some/template.html.twig', ['url' => 'https://app.example.com']);
    }

    public function testAFailureGoesToTheLogWithTheAccountAndBecomesADomainException(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Connection refused'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with('Failed to send an account email', ['user_id' => 42, 'template' => 'some/template.html.twig', 'error' => 'Connection refused']);

        $this->expectException(EmailDeliveryException::class);
        $this->expectExceptionCode(503);

        new AccountMailer($mailer, $logger, 'noreply@example.com', 'StreamVibe')
            ->send($this->ana(), 'Hello', 'some/template.html.twig', []);
    }

    private function ana(): User
    {
        $user = new User();
        $user->setEmail('ana@example.com');
        $user->id = 42;

        return $user;
    }
}
