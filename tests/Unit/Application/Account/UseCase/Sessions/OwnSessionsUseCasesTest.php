<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Account\UseCase\Sessions;

use App\Application\Account\DTO\Sessions\List\Request\ListOwnSessionsRequest;
use App\Application\Account\DTO\Sessions\Revoke\Request\RevokeOwnSessionRequest;
use App\Application\Account\DTO\Sessions\RevokeOthers\Request\RevokeOtherSessionsRequest;
use App\Application\Account\UseCase\Sessions\List\ListOwnSessionsUseCase;
use App\Application\Account\UseCase\Sessions\Revoke\RevokeOwnSessionUseCase;
use App\Application\Account\UseCase\Sessions\RevokeOthers\RevokeOtherSessionsUseCase;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * Os UseCases das próprias sessões (GET e DELETE /me/sessions, DELETE
 * /me/sessions/{sessionId}): a conta é sempre a do JWT. O que acontece no banco
 * está no OwnSessionsApiTest.
 *
 * NOTA (dez/2026): criado com as rotas.
 */
final class OwnSessionsUseCasesTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User();
        $this->user->setEmail('ana@example.com');
    }

    public function testTheListSaysWhichSessionIsAsking(): void
    {
        $sessions = $this->createMock(UserSessionsInterface::class);
        $sessions->expects($this->once())->method('activeOf')->with($this->user)->willReturn([]);

        $response = new ListOwnSessionsUseCase($this->accounts(), $sessions, $this->validator(), new IdentityTranslator())
            ->execute(new ListOwnSessionsRequest(userId: 7, currentSessionId: 9));

        self::assertSame(9, $response->current);
        self::assertSame([], $response->sessions);
        self::assertSame('Sessions retrieved successfully', $response->message);
    }

    public function testOneSessionIsEndedInTheAccountOfTheJwt(): void
    {
        $sessions = $this->createMock(UserSessionsInterface::class);
        $sessions->expects($this->once())->method('revoke')->with($this->user, 9)->willReturn(true);

        $response = new RevokeOwnSessionUseCase($this->accounts(), $sessions, $this->validator(), new IdentityTranslator())
            ->execute(new RevokeOwnSessionRequest(userId: 7, sessionId: 9));

        self::assertSame(9, $response->sessionId);
        self::assertSame('Session ended successfully', $response->message);
    }

    public function testASessionThatTheAccountDoesNotHaveIsNotFound(): void
    {
        $sessions = $this->createStub(UserSessionsInterface::class);
        $sessions->method('revoke')->willReturn(false);

        $this->expectException(BusinessLogicException::class);
        $this->expectExceptionCode(404);

        new RevokeOwnSessionUseCase($this->accounts(), $sessions, $this->validator(), new IdentityTranslator())
            ->execute(new RevokeOwnSessionRequest(userId: 7, sessionId: 9));
    }

    public function testTheOthersAreEndedAndTheOneThatAsksStays(): void
    {
        $sessions = $this->createMock(UserSessionsInterface::class);
        $sessions->expects($this->once())->method('revokeOthers')->with($this->user, 9)->willReturn(2);

        $response = new RevokeOtherSessionsUseCase($this->accounts(), $sessions, $this->validator(), new IdentityTranslator())
            ->execute(new RevokeOtherSessionsRequest(userId: 7, currentSessionId: 9));

        self::assertSame(2, $response->revokedSessions);
        self::assertSame('The other sessions ended successfully', $response->message);
    }

    public function testAnInvalidSessionIdIsRejected(): void
    {
        $sessions = $this->createMock(UserSessionsInterface::class);
        $sessions->expects($this->never())->method('revoke');

        try {
            new RevokeOwnSessionUseCase($this->accounts(), $sessions, $this->validator(), new IdentityTranslator())
                ->execute(new RevokeOwnSessionRequest(userId: 7, sessionId: 0));
            self::fail('sessionId 0 should be rejected');
        } catch (UserValidationException $exception) {
            self::assertSame(['Session_id: Session ID must be between 1 and 2147483647'], $exception->getErrors());
        }
    }

    public function testAnAccountThatIsGoneIsNotFound(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(404);

        new ListOwnSessionsUseCase(
            $this->createStub(UserRepositoryInterface::class),
            $this->createStub(UserSessionsInterface::class),
            $this->validator(),
            new IdentityTranslator(),
        )->execute(new ListOwnSessionsRequest(userId: 7, currentSessionId: null));
    }

    private function accounts(): UserRepositoryInterface
    {
        $accounts = $this->createStub(UserRepositoryInterface::class);
        $accounts->method('findById')->willReturn($this->user);

        return $accounts;
    }

    private function validator(): RequestValidator
    {
        return new RequestValidator(
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            new NullLogger(),
        );
    }
}
