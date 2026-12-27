<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use App\Infrastructure\Security\LoginAttemptLimiter;
use App\Infrastructure\Security\PasswordConfirmation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * PasswordConfirmation: a senha pedida para trocar as chaves conta no mesmo
 * limite do login, antes de ser conferida.
 *
 * NOTA (dez/2026): criado na revisão da fase 1.
 */
final class PasswordConfirmationTest extends TestCase
{
    private const string IP = '203.0.113.10';

    private const string EMAIL = 'owner@example.com';

    private const string PASSWORD = 'the right one';

    private LoginAttemptLimiter $limiter;

    private int $checked = 0;

    private PasswordConfirmation $confirmation;

    protected function setUp(): void
    {
        $this->limiter = new LoginAttemptLimiter(new ArrayAdapter(), new MockClock());

        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturnCallback(function (User $user, string $password): bool {
            $this->checked++;

            return $password === self::PASSWORD;
        });

        $this->confirmation = new PasswordConfirmation($hasher, $this->limiter, new IdentityTranslator());
    }

    public function testAWrongPasswordIsRefusedAndCounts(): void
    {
        for ($i = 0; $i < LoginAttemptLimiter::MAX_FAILURES_PER_ACCOUNT; $i++) {
            self::assertSame(UserValidationException::class, $this->outcomeOf('wrong'));
        }

        self::assertGreaterThan(0, $this->limiter->secondsUntilAllowed(self::IP, self::EMAIL), 'the login is limited too');
    }

    public function testAfterTheLimitNotEvenTheRightPasswordIsChecked(): void
    {
        for ($i = 0; $i < LoginAttemptLimiter::MAX_FAILURES_PER_ACCOUNT; $i++) {
            $this->outcomeOf('wrong');
        }

        self::assertSame(BusinessLogicException::class, $this->outcomeOf(self::PASSWORD));
        self::assertSame(LoginAttemptLimiter::MAX_FAILURES_PER_ACCOUNT, $this->checked);
    }

    public function testTheRightPasswordClearsTheCount(): void
    {
        for ($round = 0; $round < 2; $round++) {
            for ($i = 1; $i < LoginAttemptLimiter::MAX_FAILURES_PER_ACCOUNT; $i++) {
                $this->outcomeOf('wrong');
            }

            self::assertNull($this->outcomeOf(self::PASSWORD));
        }

        self::assertSame(0, $this->limiter->secondsUntilAllowed(self::IP, self::EMAIL));
    }

    /**
     * A exceção da resposta, ou null quando a senha foi aceita.
     */
    private function outcomeOf(string $password): ?string
    {
        try {
            $this->confirmation->confirm((new User())->setEmail(self::EMAIL), $password, self::IP);
        } catch (UserValidationException | BusinessLogicException $refused) {
            return $refused::class;
        }

        return null;
    }
}
