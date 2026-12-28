<?php
declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Domain\Exception\InvalidVerificationLinkException;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Authentication\EmailVerification\Verify\VerifyEmailEntryPoint;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\ExpiredSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Implementação da EmailVerificationInterface com o VerifyEmailBundle e o
 * Mailer: monta e manda o email de confirmação com o link assinado, e
 * confere o link quando o usuário o abre.
 *
 * O email leva à página do front, no idioma do email; a página confere e
 * confirma chamando a API com os parâmetros do link (os LINK_PARAMETERS do
 * VerifyEmailEntryPoint). A assinatura cobre só eles, e não o endereço nem o
 * idioma: veja o ConfirmationLinkAddress.
 *
 * NOTA (out/2026): reescrito.
 * - Implementa a porta do Application; os UseCases não dependem mais
 *   desta classe concreta. Template, assunto e remetente saíram do
 *   RegisterUserUseCase e vieram para cá. Remetente via parâmetros
 *   (app.mailer.sender_address/sender_name em config/services.yaml).
 * - O reenvio usa o template registration/resend_confirmation_email.html.twig,
 *   que existia e ninguém usava.
 * - validateLink() recebe a URL (não o Request): o Application não conhece
 *   HttpFoundation. O Request é recriado aqui para o
 *   validateEmailConfirmationFromRequest() (o validateEmailConfirmation()
 *   com string está deprecated desde o 1.17 do bundle).
 * - Saíram handleEmailConfirmation() (marcar como verificado e salvar é
 *   regra do VerifyEmailUseCase), generateConfirmationSignature() (só o
 *   /api/verify/email/resend usava — e devolvia o link assinado na
 *   resposta HTTP, o que deixava qualquer pessoa verificar o email de
 *   outra) e validateEmailConfirmation() (virou validateLink()).
 * - Falha de envio vira EmailDeliveryException (503). Antes o envio era
 *   chamado dentro de um catch (Exception) no UseCase.
 *
 * NOTA (nov/2026): o email leva à página do front
 * ({FRONTEND_UI_DOMAIN}/{locale}/auth/verify-email?expires&id&signature&token),
 * e não mais à API — quem abria o link via um JSON. A página confere e
 * confirma chamando a API com os mesmos parâmetros. O mesmo
 * FRONTEND_UI_DOMAIN do link de troca de senha.
 *
 * NOTA (dez/2026):
 * - entrou o email de quem já tem conta (sendAccountExistsEmail()), e o envio
 *   foi para o AccountMailer;
 * - a assinatura cobria a URL da API inteira, e o link só valia no endereço e no
 *   idioma do cadastro.
 */
final readonly class EmailVerifier implements EmailVerificationInterface
{
    private const string CONFIRMATION_TEMPLATE = 'registration/confirmation_email.html.twig';

    private const string RESEND_TEMPLATE = 'registration/resend_confirmation_email.html.twig';

    private const string ACCOUNT_EXISTS_TEMPLATE = 'registration/account_exists_email.html.twig';

    /**
     * @param \SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface $verifyEmailHelper
     * @param \App\Infrastructure\Security\AccountMailer                 $mailer
     * @param \Symfony\Contracts\Translation\TranslatorInterface          $translator
     * @param string                                                      $frontendDomain FRONTEND_UI_DOMAIN (ex.: https://app.example.com)
     * @param int                                                         $linkLifetime   segundos (o mesmo do VerifyEmailBundle)
     */
    public function __construct(
        private VerifyEmailHelperInterface $verifyEmailHelper,
        private AccountMailer $mailer,
        private TranslatorInterface $translator,
        private string $frontendDomain,
        private int $linkLifetime,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function sendConfirmationEmail(User $user, bool $isResend = false): void
    {
        $signature = $this->verifyEmailHelper->generateSignature(
            routeName: VerifyEmailEntryPoint::ROUTE_NAME,
            userId: (string) $user->getId(),
            userEmail: (string) $user->getEmail(),
            extraParams: ['id' => $user->getId()],
        );

        $this->mailer->send(
            $user,
            $this->translator->trans('Please confirm your email address'),
            $isResend ? self::RESEND_TEMPLATE : self::CONFIRMATION_TEMPLATE,
            [
                'confirmationUrl' => $this->frontendLink($signature->getSignedUrl()),
                'expiresAtMessageKey' => $signature->getExpirationMessageKey(),
                'expiresAtMessageData' => $signature->getExpirationMessageData(),
            ],
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function sendAccountExistsEmail(User $user): void
    {
        $this->mailer->send(
            $user,
            $this->translator->trans('You already have an account'),
            self::ACCOUNT_EXISTS_TEMPLATE,
            [],
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function linkLifetime(): int
    {
        return $this->linkLifetime;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function validateLink(string $signedUrl, User $user): void
    {
        try {
            $this->verifyEmailHelper->validateEmailConfirmationFromRequest(
                $this->signedRequest($signedUrl),
                (string) $user->getId(),
                (string) $user->getEmail(),
            );
        } catch (VerifyEmailExceptionInterface $exception) {
            throw InvalidVerificationLinkException::fromReason(
                $exception->getReason(),
                (int) $user->getId(),
                $exception instanceof \Exception ? $exception : null,
                $exception instanceof ExpiredSignatureException,
            );
        }
    }

    /**
     * O pedido que a assinatura cobre: os parâmetros do link, no endereço do
     * ConfirmationLinkAddress. O que mais vier na query (o que um programa de
     * email acrescenta, por exemplo) fica de fora.
     *
     * @param string $signedUrl
     *
     * @return \Symfony\Component\HttpFoundation\Request
     */
    private function signedRequest(string $signedUrl): Request
    {
        parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $query);

        return Request::create((new ConfirmationLinkAddress())->generate(
            VerifyEmailEntryPoint::ROUTE_NAME,
            array_intersect_key($query, array_flip(VerifyEmailEntryPoint::LINK_PARAMETERS)),
        ));
    }

    /**
     * A página do front que confirma o email, com os parâmetros do link
     * assinado, no idioma do email.
     *
     * @param string $signedUrl
     *
     * @return string
     */
    private function frontendLink(string $signedUrl): string
    {
        return sprintf(
            '%s/%s/auth/verify-email?%s',
            rtrim($this->frontendDomain, '/'),
            $this->translator->getLocale(),
            (string) parse_url($signedUrl, PHP_URL_QUERY),
        );
    }
}
