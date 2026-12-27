<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Authentication\UseCase\ResendVerification;

use App\Application\Authentication\DTO\ResendVerification\Request\ResendVerificationEmailRequest;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Authentication\UseCase\ResendVerification\ResendVerificationEmailUseCase;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Tests\Helper\HeldEmailQueue;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * ResendVerificationEmailUseCase (POST /resend-verification).
 *
 * NOTA (out/2026): criado quando o reenvio virou UseCase próprio (antes
 * era um "modo" do RegisterUserUseCase ligado por flag, sem teste).
 *
 * NOTA (dez/2026): a resposta é a mesma para qualquer email; o que muda sai
 * depois dela, por email.
 */
final class ResendVerificationEmailUseCaseTest extends TestCase
{
    private HeldEmailQueue $queue;

    protected function setUp(): void
    {
        $this->queue = new HeldEmailQueue();
    }

    public function testUnverifiedAccountGetsTheEmailAgain(): void
    {
        $user = $this->makeUser(verified: false);
        $emails = $this->createMock(EmailVerificationInterface::class);
        $emails->expects($this->once())->method('sendConfirmationEmail')->with($user, true);
        $emails->expects($this->never())->method('sendAccountExistsEmail');

        $this->makeUseCase($this->userRepositoryReturning($user), $emails)
            ->execute(new ResendVerificationEmailRequest(email: 'user@example.com'));

        self::assertSame(1, $this->queue->count(), 'the email has to wait for the response');
        $this->queue->run();
    }

    /**
     * Antes: 409 na tela, e o dono do email não recebia nada.
     */
    public function testTheOwnerOfAReadyAccountIsToldByEmail(): void
    {
        $user = $this->makeUser(verified: true);
        $emails = $this->createMock(EmailVerificationInterface::class);
        $emails->expects($this->never())->method('sendConfirmationEmail');
        $emails->expects($this->once())->method('sendAccountExistsEmail')->with($user);

        $this->makeUseCase($this->userRepositoryReturning($user), $emails)
            ->execute(new ResendVerificationEmailRequest(email: 'user@example.com'));
        $this->queue->run();
    }

    public function testNothingIsSentToAnEmailWithoutAccount(): void
    {
        $this->makeUseCase($this->userRepositoryReturning(null), $this->createStub(EmailVerificationInterface::class))
            ->execute(new ResendVerificationEmailRequest(email: 'ghost@example.com'));

        self::assertSame(0, $this->queue->count());
    }

    public function testTheAnswerIsTheSameForEveryEmail(): void
    {
        $answers = [];

        foreach ([null, $this->makeUser(verified: true), $this->makeUser(verified: false)] as $user) {
            $emails = $this->createStub(EmailVerificationInterface::class);
            $emails->method('linkLifetime')->willReturn(3600);
            $response = $this->makeUseCase($this->userRepositoryReturning($user), $emails)
                ->execute(new ResendVerificationEmailRequest(email: 'user@example.com'));
            $answers[] = [$response->expiresIn, $response->message];
        }

        $expected = [
            3600,
            'If an account with this email exists and is not verified, a verification email has been sent.',
        ];
        self::assertSame([$expected, $expected, $expected], $answers);
    }

    public function testInvalidEmailIsRejectedBeforeAnyLookup(): void
    {
        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository->expects($this->never())->method('findByEmail');

        $useCase = $this->makeUseCase($userRepository, $this->createStub(EmailVerificationInterface::class));

        $this->expectException(UserValidationException::class);
        $this->expectExceptionCode(400);

        $useCase->execute(new ResendVerificationEmailRequest(email: 'not-an-email'));
    }

    public function testTooManyRequestsStopBeforeAnyLookup(): void
    {
        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository->expects($this->never())->method('findByEmail');
        $limiter = $this->createStub(AccountRequestLimiterInterface::class);
        $limiter->method('attempt')->willThrowException(new RateLimitExceededException('Too many emails requested. Wait a while and try again.'));

        $this->expectException(RateLimitExceededException::class);

        $this->makeUseCase($userRepository, $this->createStub(EmailVerificationInterface::class), $limiter)
            ->execute(new ResendVerificationEmailRequest(email: 'user@example.com'));
    }

    private function makeUseCase(
        UserRepositoryInterface $userRepository,
        EmailVerificationInterface $emailVerification,
        ?AccountRequestLimiterInterface $limiter = null,
    ): ResendVerificationEmailUseCase {
        return new ResendVerificationEmailUseCase(
            userRepository: $userRepository,
            emailVerification: $emailVerification,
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
}
