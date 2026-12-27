<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\User\Entity\User;
use App\Infrastructure\Security\UnknownAccountLoginListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * UnknownAccountLoginListener: sem conta, um hash a mais, com o hasher das
 * contas; com a senha errada ou acima do limite, nenhum.
 *
 * NOTA (dez/2026): criado na revisão da fase 1.
 */
final class UnknownAccountLoginListenerTest extends TestCase
{
    public function testAnUnknownAccountCostsOneHash(): void
    {
        $this->failLoginWith(new BadCredentialsException('Bad credentials.', 0, new UserNotFoundException()), hashes: 1);
    }

    public function testAWrongPasswordCostsNothingElse(): void
    {
        $this->failLoginWith(new BadCredentialsException('The presented password is invalid.'), hashes: 0);
    }

    public function testARefusedAttemptCostsNothing(): void
    {
        $this->failLoginWith(new TooManyLoginAttemptsAuthenticationException(15), hashes: 0);
    }

    private function failLoginWith(AuthenticationException $exception, int $hashes): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->expects($this->exactly($hashes))->method('hash')->willReturn('hash');
        $factory = $this->createMock(PasswordHasherFactoryInterface::class);
        $factory->expects($this->exactly($hashes))->method('getPasswordHasher')->with(User::class)->willReturn($hasher);

        new UnknownAccountLoginListener($factory)->onLoginFailure(new LoginFailureEvent(
            $exception,
            $this->createStub(AuthenticatorInterface::class),
            Request::create('/api/login_check', 'POST'),
            null,
            'login',
        ));
    }
}
