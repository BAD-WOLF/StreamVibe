<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Shared\Port\PasswordConfirmationInterface;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Confere a senha da conta com a mesma contagem do login
 * (LoginAttemptLimiter): quem tem só o token não consegue ficar adivinhando
 * a senha por aqui. Como no login, a tentativa conta antes de a senha ser
 * conferida, e o acerto a devolve.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class PasswordConfirmation implements PasswordConfirmationInterface
{
    /**
     * @param \Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface $passwordHasher
     * @param \App\Infrastructure\Security\LoginAttemptLimiter $limiter
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
        private LoginAttemptLimiter $limiter,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function confirm(User $user, #[SensitiveParameter] string $password, string $ip): void
    {
        $email = (string) $user->getEmail();

        $wait = $this->limiter->attempt($ip, $email);

        if ($wait > 0) {
            throw BusinessLogicException::tooManyAttempts(
                $this->translator->trans('Too many wrong passwords: wait a few minutes and try again'),
                $wait,
            );
        }

        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            throw UserValidationException::multipleValidationErrors([
                'password' => $this->translator->trans('This is not the password of your account'),
            ]);
        }

        $this->limiter->recordSuccess($ip, $email);
    }
}
