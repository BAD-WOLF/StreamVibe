<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Authentication\UseCase\Register;

use App\Application\Authentication\DTO\Register\Request\RegisterUserRequest;
use App\Application\Authentication\Port\AccountEmailQueueInterface;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Authentication\Port\RefreshTokenRevokerInterface;
use App\Application\Authentication\UseCase\Register\RegisterUserUseCase;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\EmailDeliveryException;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\Exception\UserAlreadyExistsException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Tests\Helper\HeldEmailQueue;
use ArrayObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * RegisterUserUseCase (POST /register): a resposta é a mesma para qualquer
 * email, e o que muda vai só para a caixa de entrada, depois dela.
 *
 * O validador é um dublê: as regras de senha consultam o haveibeenpwned. Elas
 * são exercitadas no RegistrationApiTest.
 *
 * NOTA (dez/2026): criado na revisão de segurança da fase 6.
 */
final class RegisterUserUseCaseTest extends TestCase
{
    private HeldEmailQueue $queue;

    protected function setUp(): void
    {
        $this->queue = new HeldEmailQueue();
    }

    public function testANewEmailCreatesTheAccountAndGetsTheLinkAfterTheResponse(): void
    {
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('save')
            ->with(self::callback(static fn (User $user): bool => $user->getEmail() === 'ana@example.com'
                && $user->getPassword() === 'hash of SecurePassword123!'
            && !$user->isVerified()));

        /** @var ArrayObject<int, string> $sent */
        $sent = new ArrayObject();
        $emails = $this->createMock(EmailVerificationInterface::class);
        $emails->expects($this->once())
            ->method('sendConfirmationEmail')
            ->with(self::isInstanceOf(User::class), false)
            ->willReturnCallback(static function (User $user) use ($sent): void {
                $sent->append((string) $user->getEmail());
            });

        $this->useCase($repository, emails: $emails)->execute($this->request());

        self::assertSame([], $sent->getArrayCopy(), 'the email has to wait for the response');

        $this->queue->run();

        self::assertSame(['ana@example.com'], $sent->getArrayCopy());
    }

    public function testAReadyAccountIsLeftAloneAndItsOwnerIsTold(): void
    {
        $user = $this->account(verified: true);
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->method('findByEmail')->willReturn($user);
        $repository->expects($this->never())->method('save');
        $emails = $this->createMock(EmailVerificationInterface::class);
        $emails->expects($this->never())->method('sendConfirmationEmail');
        $emails->expects($this->once())->method('sendAccountExistsEmail')->with($user);

        $this->useCase($repository, emails: $emails)->execute($this->request());
        $this->queue->run();

        self::assertSame('old hash', $user->getPassword());
    }

    /**
     * Quem se cadastra depois é quem vale: a senha de um cadastro que ninguém
     * confirmou pode ser de outra pessoa.
     */
    public function testAnUnconfirmedAccountTakesTheNewPassword(): void
    {
        $user = $this->account(verified: false);
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->method('findByEmail')->willReturn($user);
        $repository->expects($this->once())->method('save')->with($user);
        $emails = $this->createMock(EmailVerificationInterface::class);
        $emails->expects($this->once())->method('sendConfirmationEmail')->with($user, true);

        $this->useCase($repository, emails: $emails)->execute($this->request());
        $this->queue->run();

        self::assertSame('hash of SecurePassword123!', $user->getPassword());
        self::assertFalse($user->isVerified());
    }

    public function testTheAnswerIsTheSameForEveryEmail(): void
    {
        $answers = [];

        foreach ([null, $this->account(verified: true), $this->account(verified: false)] as $user) {
            $repository = $this->createStub(UserRepositoryInterface::class);
            $repository->method('findByEmail')->willReturn($user);
            $response = $this->useCase($repository)->execute($this->request());
            $answers[] = [$response->expiresIn, $response->message];
        }

        $expected = [3600, 'We sent an email to this address. Open it to continue.'];
        self::assertSame([$expected, $expected, $expected], $answers);
    }

    /**
     * A senha é a parte lenta: sem calculá-la, a resposta de uma conta que já
     * existe viria antes.
     */
    public function testThePasswordIsHashedEvenWhenItWillNotBeUsed(): void
    {
        $repository = $this->createStub(UserRepositoryInterface::class);
        $repository->method('findByEmail')->willReturn($this->account(verified: true));
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->once())->method('hashPassword')->willReturn('hash');

        $this->useCase($repository, hasher: $hasher)->execute($this->request());
    }

    /**
     * Dois cadastros do mesmo email no mesmo instante: o banco recusa o
     * segundo, e ele responde como o primeiro, sem outro email.
     */
    public function testALostRaceAnswersTheSameWithoutAnotherEmail(): void
    {
        $repository = $this->createStub(UserRepositoryInterface::class);
        $repository->method('save')->willThrowException(new UserAlreadyExistsException('A user with this email already exists'));

        $response = $this->useCase($repository)->execute($this->request());

        self::assertSame(3600, $response->expiresIn);
        self::assertSame(0, $this->queue->count());
    }

    public function testTooManyRequestsStopBeforeTheAccountIsLookedUp(): void
    {
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->expects($this->never())->method('findByEmail');
        $limiter = $this->createMock(AccountRequestLimiterInterface::class);
        $limiter->expects($this->once())
            ->method('attempt')
            ->with('ana@example.com')
            ->willThrowException(new RateLimitExceededException('Too many emails requested. Wait a while and try again.'));

        $this->expectException(RateLimitExceededException::class);

        $this->useCase($repository, limiter: $limiter)->execute($this->request());
    }

    public function testNothingIsCreatedWhenTheMailServerIsDown(): void
    {
        $repository = $this->createMock(UserRepositoryInterface::class);
        $repository->expects($this->never())->method('save');
        $queue = $this->createStub(AccountEmailQueueInterface::class);
        $queue->method('ensureAvailable')->willThrowException(new EmailDeliveryException('The mail server did not answer'));

        $this->expectException(EmailDeliveryException::class);

        $this->useCase($repository, queue: $queue)->execute($this->request());
    }

    private function request(): RegisterUserRequest
    {
        return new RegisterUserRequest(email: 'ana@example.com', password: 'SecurePassword123!', agreeTerms: true);
    }

    private function account(bool $verified): User
    {
        $user = new User();
        $user->setEmail('ana@example.com')->setPassword('old hash')->setIsVerified($verified);
        $user->id = 42;

        return $user;
    }

    private function useCase(
        UserRepositoryInterface $repository,
        ?UserPasswordHasherInterface $hasher = null,
        ?AccountRequestLimiterInterface $limiter = null,
        ?AccountEmailQueueInterface $queue = null,
        ?EmailVerificationInterface $emails = null,
    ): RegisterUserUseCase {
        if ($emails === null) {
            $emails = $this->createStub(EmailVerificationInterface::class);
            $emails->method('linkLifetime')->willReturn(3600);
        }

        if ($hasher === null) {
            $hasher = $this->createStub(UserPasswordHasherInterface::class);
            $hasher->method('hashPassword')->willReturnCallback(
                static fn (User $user, string $password): string => 'hash of '.$password,
            );
        }

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        return new RegisterUserUseCase(
            userRepository: $repository,
            passwordHasher: $hasher,
            emailVerification: $emails,
            emailQueue: $queue ?? $this->queue,
            requestLimiter: $limiter ?? $this->createStub(AccountRequestLimiterInterface::class),
            refreshTokenRevoker: $this->createStub(RefreshTokenRevokerInterface::class),
            requestValidator: new RequestValidator($validator, new NullLogger()),
            logger: new NullLogger(),
            translator: new IdentityTranslator(),
        );
    }
}
