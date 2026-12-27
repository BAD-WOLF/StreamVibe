<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Exception\InvalidVerificationLinkException;
use App\Domain\User\Entity\User;
use App\Infrastructure\Security\AccountMailer;
use App\Infrastructure\Security\EmailVerifier;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\IdentityTranslator;
use SymfonyCasts\Bundle\VerifyEmail\Generator\VerifyEmailTokenGenerator;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\Util\VerifyEmailQueryUtility;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * EmailVerifier: o email de confirmação leva à página do front, com os
 * parâmetros e o idioma do link assinado da API.
 *
 * NOTA (nov/2026): criado quando o link deixou de apontar para a API.
 * NOTA (dez/2026): e o email de quem já tem conta, e um link vencido se
 * distingue de um adulterado.
 */
final class EmailVerifierTest extends TestCase
{
    private ?TemplatedEmail $sent = null;

    public function testTheEmailLinksToTheFrontWithTheSignedParameters(): void
    {
        $helper = $this->createStub(VerifyEmailHelperInterface::class);
        $helper->method('generateSignature')->willReturn(new VerifyEmailSignatureComponents(
            new DateTimeImmutable('+1 hour'),
            'http://api.example.com/es/api/verify/email?expires=1700000000&id=42&signature=abc%3D&token=xyz',
            time(),
        ));

        $this->verifier($helper)->sendConfirmationEmail($this->ana());

        self::assertInstanceOf(TemplatedEmail::class, $this->sent);
        self::assertSame(
            'https://app.example.com/es/auth/verify-email?expires=1700000000&id=42&signature=abc%3D&token=xyz',
            $this->sent->getContext()['confirmationUrl'],
        );
        self::assertSame('registration/confirmation_email.html.twig', $this->sent->getHtmlTemplate());
    }

    public function testTheOwnerOfAnAccountIsToldThatItExistsWithoutAnyLinkOfTheApi(): void
    {
        $helper = $this->createMock(VerifyEmailHelperInterface::class);
        $helper->expects($this->never())->method('generateSignature');

        $this->verifier($helper)->sendAccountExistsEmail($this->ana());

        self::assertInstanceOf(TemplatedEmail::class, $this->sent);
        self::assertSame('ana@example.com', $this->sent->getTo()[0]->getAddress());
        self::assertSame('registration/account_exists_email.html.twig', $this->sent->getHtmlTemplate());
    }

    /**
     * Com o helper de verdade: a assinatura é conferida antes da validade, e só
     * um link nosso chega a ser "vencido".
     */
    #[TestWith([3600, '', null])]
    #[TestWith([-60, '', true])]
    #[TestWith([3600, 'x', false])]
    #[TestWith([-60, 'x', false])]
    public function testARefusedLinkTellsWhetherItIsOnlyExpired(int $lifetime, string $tampering, ?bool $expired): void
    {
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters): string => 'http://api.example.com/en/api/verify/email?' . http_build_query($parameters),
        );
        $helper = new VerifyEmailHelper(
            $router,
            new UriSigner('secret', 'signature'),
            new VerifyEmailQueryUtility(),
            new VerifyEmailTokenGenerator('secret'),
            $lifetime,
        );
        $link = $helper->generateSignature('api_verify_email', '42', 'ana@example.com', ['id' => 42])->getSignedUrl();

        try {
            $this->verifier($helper)->validateLink($link . $tampering, $this->ana());
            self::assertNull($expired);
        } catch (InvalidVerificationLinkException $exception) {
            self::assertSame($expired, $exception->isExpired());
        }
    }

    private function verifier(VerifyEmailHelperInterface $helper): EmailVerifier
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (TemplatedEmail $email): void {
            $this->sent = $email;
        });

        return new EmailVerifier(
            $helper,
            new AccountMailer($mailer, new NullLogger(), 'noreply@example.com', 'StreamVibe'),
            new IdentityTranslator(),
            'https://app.example.com/',
            3600,
        );
    }

    private function ana(): User
    {
        $user = new User();
        $user->setEmail('ana@example.com')->setPassword('hashed-password');
        $user->id = 42;

        return $user;
    }
}
