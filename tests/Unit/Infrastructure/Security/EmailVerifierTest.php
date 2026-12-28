<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Exception\InvalidVerificationLinkException;
use App\Domain\User\Entity\User;
use App\Infrastructure\Security\AccountMailer;
use App\Infrastructure\Security\ConfirmationLinkAddress;
use App\Infrastructure\Security\EmailVerifier;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\IdentityTranslator;
use SymfonyCasts\Bundle\VerifyEmail\Generator\VerifyEmailTokenGenerator;
use SymfonyCasts\Bundle\VerifyEmail\Util\VerifyEmailQueryUtility;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * EmailVerifier: o email de confirmação leva à página do front, com os
 * parâmetros do link assinado e o idioma do email.
 *
 * NOTA (nov/2026): criado quando o link deixou de apontar para a API.
 * NOTA (dez/2026): e o email de quem já tem conta; um link vencido se
 * distingue de um adulterado; e o link vale em qualquer endereço e idioma.
 */
final class EmailVerifierTest extends TestCase
{
    private ?TemplatedEmail $sent = null;

    public function testTheEmailLinksToTheFrontWithTheSignedParametersInTheLanguageOfTheEmail(): void
    {
        $this->verifier($this->helper(), 'es')->sendConfirmationEmail($this->ana());

        self::assertInstanceOf(TemplatedEmail::class, $this->sent);
        self::assertSame('registration/confirmation_email.html.twig', $this->sent->getHtmlTemplate());

        $link = $this->sent->getContext()['confirmationUrl'];
        self::assertIsString($link);
        self::assertStringStartsWith('https://app.example.com/es/auth/verify-email?', $link);

        parse_str((string) parse_url($link, PHP_URL_QUERY), $parameters);
        self::assertSame(['expires', 'id', 'signature', 'token'], array_keys($parameters));
        self::assertSame('42', $parameters['id']);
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
     * A assinatura é conferida antes da validade, e só um link nosso chega a ser
     * "vencido".
     */
    #[TestWith([3600, '', null])]
    #[TestWith([-60, '', true])]
    #[TestWith([3600, 'x', false])]
    #[TestWith([-60, 'x', false])]
    public function testARefusedLinkTellsWhetherItIsOnlyExpired(int $lifetime, string $tampering, ?bool $expired): void
    {
        $helper = $this->helper($lifetime);

        try {
            $this->verifier($helper)->validateLink('http://api.example.com/en/api/verify/email?'.$this->signedQuery($helper).$tampering, $this->ana());
            self::assertNull($expired);
        } catch (InvalidVerificationLinkException $exception) {
            self::assertSame($expired, $exception->isExpired());
        }
    }

    /**
     * Quem se cadastra por um endereço pode abrir o email por outro (o IP do WSL
     * e localhost, por exemplo), e trocar o idioma da página.
     */
    #[DoesNotPerformAssertions]
    #[TestWith(['http://localhost:8000/en/api/verify/email?%s'])]
    #[TestWith(['http://172.24.176.65:8000/pt_BR/api/verify/email?%s'])]
    #[TestWith(['https://streamvibe.example.com/es/api/verify/email/validate?utm_source=mail&%s&_locale=xx'])]
    public function testTheLinkWorksAtAnyAddressAndInAnyLanguage(string $address): void
    {
        $helper = $this->helper();

        $this->verifier($helper)->validateLink(sprintf($address, $this->signedQuery($helper)), $this->ana());
    }

    public function testTheLinkOfAnAccountDoesNotServeAnother(): void
    {
        $helper = $this->helper();
        $query = str_replace('id=42', 'id=43', $this->signedQuery($helper));

        $this->expectException(InvalidVerificationLinkException::class);

        $this->verifier($helper)->validateLink('http://localhost:8000/en/api/verify/email?'.$query, $this->ana());
    }

    private function helper(int $lifetime = 3600): VerifyEmailHelper
    {
        return new VerifyEmailHelper(
            new ConfirmationLinkAddress(),
            new UriSigner('secret', 'signature'),
            new VerifyEmailQueryUtility(),
            new VerifyEmailTokenGenerator('secret'),
            $lifetime,
        );
    }

    private function signedQuery(VerifyEmailHelper $helper): string
    {
        $link = $helper->generateSignature('api_verify_email', '42', 'ana@example.com', ['id' => 42])->getSignedUrl();

        return (string) parse_url($link, PHP_URL_QUERY);
    }

    private function verifier(VerifyEmailHelperInterface $helper, string $locale = 'en'): EmailVerifier
    {
        $translator = new IdentityTranslator();
        $translator->setLocale($locale);

        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (TemplatedEmail $email): void {
            $this->sent = $email;
        });

        return new EmailVerifier(
            $helper,
            new AccountMailer($mailer, new NullLogger(), 'noreply@example.com', 'StreamVibe'),
            $translator,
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
