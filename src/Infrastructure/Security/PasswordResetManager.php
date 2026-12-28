<?php
declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Authentication\Port\PasswordResetInterface;
use App\Application\Authentication\Port\PasswordResetToken;
use App\Application\Authentication\Port\ValidatedPasswordResetToken;
use App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface;
use App\Domain\Exception\ExpiredResetTokenException;
use App\Domain\Exception\InvalidResetTokenException;
use App\Domain\Exception\ResetTokenNotFoundException;
use App\Domain\User\Entity\User;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ExpiredResetPasswordTokenException;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Implementação da PasswordResetInterface com o ResetPasswordBundle e o
 * Mailer. Traduz as exceções do bundle para as do Domain:
 *
 * | bundle                              | Domain                          | HTTP |
 * |-------------------------------------|---------------------------------|------|
 * | ExpiredResetPasswordTokenException  | ExpiredResetTokenException      | 410  |
 * | outras (token inválido/inexistente) | InvalidResetTokenException      | 400  |
 * | removeResetRequest() sem pedido     | ResetTokenNotFoundException     | 404  |
 *
 * NOTA (out/2026): criado na divisão do antigo ResetUserPasswordUseCase.
 * O que era repetido lá em cada método (chamar o bundle, converter
 * DateTime em DateTimeImmutable, mapear as exceções, montar o
 * TemplatedEmail) ficou aqui uma vez. O email usa o mesmo template
 * (reset_password/email.html.twig) com as mesmas variáveis; o
 * "request_info" (IP e user agent) que ia no contexto saiu — o template
 * nunca o usou.
 *
 * NOTA (dez/2026): o limite do bundle (um link por hora) foi desligado
 * (config/packages/reset_password.yaml): só valia para quem tem conta, e por
 * isso dizia quem tem. Quem limita é o AccountRequestLimiter. O envio foi
 * para o AccountMailer.
 */
final readonly class PasswordResetManager implements PasswordResetInterface
{
    /**
     * Tamanho do "selector" no começo do token (ResetPasswordHelper::SELECTOR_LENGTH,
     * que é privado no bundle).
     */
    private const int SELECTOR_LENGTH = 20;

    private const string EMAIL_TEMPLATE = 'reset_password/email.html.twig';

    private const string PASSWORD_CHANGED_TEMPLATE = 'reset_password/password_changed_email.html.twig';

    /**
     * @param \SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface                    $resetPasswordHelper
     * @param \App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface $resetRequestRepository
     * @param \App\Infrastructure\Security\AccountMailer                                        $mailer
     * @param \Symfony\Contracts\Translation\TranslatorInterface                                 $translator
     */
    public function __construct(
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private ResetPasswordSolicitationRepositoryInterface $resetRequestRepository,
        private AccountMailer $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function generateToken(User $user): PasswordResetToken
    {
        $resetToken = $this->resetPasswordHelper->generateResetToken($user);

        return new PasswordResetToken(
            token: $resetToken->getToken(),
            expiresAt: DateTimeImmutable::createFromInterface($resetToken->getExpiresAt()),
            expirationMessageKey: $resetToken->getExpirationMessageKey(),
            expirationMessageData: $resetToken->getExpirationMessageData(),
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function sendResetEmail(User $user, PasswordResetToken $token): void
    {
        $this->mailer->send(
            $user,
            $this->translator->trans('Password Reset Request - StreamVibe'),
            self::EMAIL_TEMPLATE,
            ['resetToken' => $token],
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function sendPasswordChangedEmail(User $user): void
    {
        $this->mailer->send(
            $user,
            $this->translator->trans('Your password was changed'),
            self::PASSWORD_CHANGED_TEMPLATE,
            [],
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function linkLifetime(): int
    {
        return $this->resetPasswordHelper->getTokenLifetime();
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function validateToken(string $token): ValidatedPasswordResetToken
    {
        try {
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ExpiredResetPasswordTokenException $exception) {
            throw ExpiredResetTokenException::tokenExpired($token);
        } catch (ResetPasswordExceptionInterface $exception) {
            throw InvalidResetTokenException::fromReason(
                $exception->getReason(),
                $exception instanceof \Exception ? $exception : null,
            );
        }

        if (!$user instanceof User) {
            throw InvalidResetTokenException::fromReason('The password reset token does not belong to a user');
        }

        // O bundle já conferiu o token; a solicitação dele dá a validade.
        $resetRequest = $this->resetRequestRepository->findBySelector(
            substr($token, 0, self::SELECTOR_LENGTH),
        );

        if ($resetRequest === null) {
            throw ResetTokenNotFoundException::byToken($token);
        }

        return new ValidatedPasswordResetToken(
            user: $user,
            expiresAt: DateTimeImmutable::createFromInterface($resetRequest->getExpiresAt()),
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function removeToken(string $token): void
    {
        try {
            $this->resetPasswordHelper->removeResetRequest($token);
        } catch (ResetPasswordExceptionInterface $exception) {
            throw ResetTokenNotFoundException::byToken($token);
        }
    }
}
