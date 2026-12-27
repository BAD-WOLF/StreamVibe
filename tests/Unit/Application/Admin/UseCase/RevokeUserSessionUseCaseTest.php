<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Admin\UseCase;

use App\Application\Admin\DTO\User\Session\Request\RevokeUserSessionRequest;
use App\Application\Admin\UseCase\User\Session\RevokeUserSessionUseCase;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\PermissionDeniedException;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Domain\User\ValueObject\Role;
use App\Tests\Unit\Application\Admin\AdminTestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * RevokeUserSessionUseCase: encerra uma sessão só, das contas que quem pediu
 * administra, e registra.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final class RevokeUserSessionUseCaseTest extends AdminTestCase
{
    public function testEndsTheSessionAndRecordsIt(): void
    {
        $response = $this->useCase($this->users($this->user(1, Role::Admin), $this->user(2, Role::User)), activeSessions: 2)
            ->execute(new RevokeUserSessionRequest(userId: 2, sessionId: 2, actorId: 1));

        self::assertSame([2, 2], [$response->userId, $response->sessionId]);
        self::assertSame(['revoke:2:2', 'audit:sessions_revoked:flush'], $this->events);
        self::assertSame(['role' => 'ROLE_USER', 'revoked_sessions' => 1], $this->entries[0]->details);
    }

    public function testASessionThatTheAccountDoesNotHaveIsNotFound(): void
    {
        try {
            $this->useCase($this->users($this->user(1, Role::Admin), $this->user(2, Role::User)), activeSessions: 1)
                ->execute(new RevokeUserSessionRequest(userId: 2, sessionId: 7, actorId: 1));
            self::fail('the session does not exist');
        } catch (BusinessLogicException $exception) {
            self::assertSame(404, $exception->getCode());
        }

        self::assertSame([], $this->entries);
    }

    public function testAnAdminCannotEndTheSessionOfAnOwner(): void
    {
        $this->expectException(PermissionDeniedException::class);

        $this->useCase($this->users($this->user(1, Role::Admin), $this->user(2, Role::Owner)), activeSessions: 1)
            ->execute(new RevokeUserSessionRequest(userId: 2, sessionId: 1, actorId: 1));
    }

    private function useCase(UserRepositoryInterface $users, int $activeSessions): RevokeUserSessionUseCase
    {
        return new RevokeUserSessionUseCase(
            accounts: $this->accounts($users),
            sessions: $this->sessions($activeSessions),
            auditTrail: $this->auditTrail(),
            requestValidator: $this->validator(),
            translator: new IdentityTranslator(),
        );
    }
}
