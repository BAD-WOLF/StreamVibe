<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Authentication\UseCase\ResetPassword\Solicitation;

use App\Application\Authentication\DTO\ResetPassword\Solicitation\Request\RequestPasswordResetRequest;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\PasswordResetInterface;
use App\Application\Authentication\Port\PasswordResetToken;
use App\Application\Authentication\UseCase\ResetPassword\Solicitation\RequestPasswordResetUseCase;
use App\Application\Shared\RequestValidator;
use App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Tests\Helper\HeldEmailQueue;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * RequestPasswordResetUseCase (POST /reset-password) isolado, com as portas
 * como dublês e a validação real (Symfony Validator lendo os atributos do
 * Request DTO).
 *
 * NOTA (out/2026): substitui parte do antigo ResetUserPasswordUseCaseTest
 * (o UseCase foi dividido em cinco).
 *
 * NOTA (dez/2026): a resposta é a mesma para qualquer email; o link sai
 * depois dela, também para a conta que ainda não confirmou o email.
 */
final class RequestPasswordResetUseCaseTest extends TestCase
{
    private HeldEmailQueue $queue;

    protected function setUp(): void
    {
        $this->queue = new HeldEmailQueue();
    }

    #[TestWith([true], 'verified')]
    #[TestWith([false], 'not verified yet')]
    public function testAnAccountGetsANewLinkAfterTheResponse(bool $verified): void
    {
        $user = $this->makeUser($verified);
        $token = $this->makeToken();

        $repository = $this->createMock(ResetPasswordSolicitationRepositoryInterface::class);
        $repository->expects($this->once())->method('removeExpiredRequestsFor')->with($user)->willReturn(1);

        $passwordReset = $this->createMock(PasswordResetInterface::class);
        $passwordReset->expects($this->once())->method('generateToken')->with($user)->willReturn($token);
        $passwordReset->expects($this->once())->method('sendResetEmail')->with($user, $token);

        $this->makeUseCase($this->userRepositoryReturning($user), $passwordReset, $repository)
            ->execute(new RequestPasswordResetRequest(email: 'user@example.com'));

        self::assertSame(1, $this->queue->count(), 'the link has to wait for the response');
        $this->queue->run();
    }

    public function testNothingIsSentToAnEmailWithoutAccount(): void
    {
        $this->makeUseCase($this->userRepositoryReturning(null), $this->createStub(PasswordResetInterface::class))
            ->execute(new RequestPasswordResetRequest(email: 'ghost@example.com'));

        self::assertSame(0, $this->queue->count());
    }

    public function testTheAnswerIsTheSameForEveryEmail(): void
    {
        $answers = [];

        foreach ([null, $this->makeUser(true), $this->makeUser(false)] as $user) {
            $passwordReset = $this->createStub(PasswordResetInterface::class);
            $passwordReset->method('linkLifetime')->willReturn(3600);
            $response = $this->makeUseCase($this->userRepositoryReturning($user), $passwordReset)
                ->execute(new RequestPasswordResetRequest(email: 'user@example.com'));
            $answers[] = [$response->expiresIn, $response->message];
        }

        $expected = [3600, 'If an account with this email exists, a password reset link has been sent.'];
        self::assertSame([$expected, $expected, $expected], $answers);
    }

    public function testInvalidEmailIsRejectedBeforeAnyLookup(): void
    {
        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository->expects($this->never())->method('findByEmail');

        try {
            $this->makeUseCase($userRepository, $this->createStub(PasswordResetInterface::class))
                ->execute(new RequestPasswordResetRequest(email: 'not-an-email'));
            self::fail('An invalid email should be rejected');
        } catch (UserValidationException $exception) {
            self::assertSame(400, $exception->getCode());
            self::assertSame(
                ['Email: Please provide a valid email address'],
                $exception->getErrors(),
            );
        }
    }

    public function testTooManyRequestsStopBeforeAnyLookup(): void
    {
        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository->expects($this->never())->method('findByEmail');
        $limiter = $this->createStub(AccountRequestLimiterInterface::class);
        $limiter->method('attempt')->willThrowException(new RateLimitExceededException('Too many emails requested. Wait a while and try again.'));

        $this->expectException(RateLimitExceededException::class);

        $this->makeUseCase($userRepository, $this->createStub(PasswordResetInterface::class), limiter: $limiter)
            ->execute(new RequestPasswordResetRequest(email: 'user@example.com'));
    }

    private function makeUseCase(
        UserRepositoryInterface $userRepository,
        PasswordResetInterface $passwordReset,
        ?ResetPasswordSolicitationRepositoryInterface $resetRequestRepository = null,
        ?AccountRequestLimiterInterface $limiter = null,
    ): RequestPasswordResetUseCase {
        return new RequestPasswordResetUseCase(
            userRepository: $userRepository,
            resetRequestRepository: $resetRequestRepository ?? $this->createStub(ResetPasswordSolicitationRepositoryInterface::class),
            passwordReset: $passwordReset,
            emailQueue: $this->queue,
            requestLimiter: $limiter ?? $this->createStub(AccountRequestLimiterInterface::class),
            requestValidator: new RequestValidator(
                Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
                new NullLogger(),
            ),
            logger: new NullLogger(),
            translator: new IdentityTranslator(),
        );
    }

    private function userRepositoryReturning(?User $user): UserRepositoryInterface
    {
        $userRepository = $this->createStub(UserRepositoryInterface::class);
        $userRepository->method('findByEmail')->willReturn($user);

        return $userRepository;
    }

    private function makeUser(bool $verified): User
    {
        $user = new User();
        $user->setEmail('user@example.com');
        $user->setPassword('hashed-password');
        $user->setIsVerified($verified);
        $user->id = 42;

        return $user;
    }

    private function makeToken(): PasswordResetToken
    {
        return new PasswordResetToken(
            token: str_repeat('a', 40),
            expiresAt: new DateTimeImmutable('+1 hour'),
            expirationMessageKey: '%count% hour|%count% hours',
            expirationMessageData: ['%count%' => 1],
        );
    }
}
