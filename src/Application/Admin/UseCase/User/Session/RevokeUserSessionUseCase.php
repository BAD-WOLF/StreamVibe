<?php

declare(strict_types = 1);

namespace App\Application\Admin\UseCase\User\Session;

use App\Application\Admin\DTO\User\Session\Request\RevokeUserSessionRequest;
use App\Application\Admin\DTO\User\Session\Response\RevokeUserSessionResponse;
use App\Application\Admin\Shared\AccountAdministration;
use App\Application\Admin\Shared\AuditTrail;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Encerra uma sessão de uma conta, a de um navegador só
 * (DELETE /admin/users/{userId}/sessions/{sessionId}, ROLE_ADMIN): ele sai
 * na hora e precisa de um login novo.
 *
 * 404 quando a conta não tem essa sessão (ela pode ter acabado agora). No
 * log é a mesma ação de encerrar todas, com revoked_sessions 1.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final readonly class RevokeUserSessionUseCase
{
    /**
     * @param \App\Application\Admin\Shared\AccountAdministration $accounts
     * @param \App\Application\Authentication\Port\UserSessionsInterface   $sessions
     * @param \App\Application\Admin\Shared\AuditTrail            $auditTrail
     * @param \App\Application\Shared\RequestValidator            $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface  $translator
     */
    public function __construct(
        private AccountAdministration $accounts,
        private UserSessionsInterface $sessions,
        private AuditTrail $auditTrail,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Admin\DTO\User\Session\Request\RevokeUserSessionRequest $request
     *
     * @return \App\Application\Admin\DTO\User\Session\Response\RevokeUserSessionResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\PermissionDeniedException
     */
    public function execute(RevokeUserSessionRequest $request): RevokeUserSessionResponse
    {
        $this->requestValidator->validate($request, 'admin_revoke_session_request', [
            'user_id' => $request->userId,
            'session_id' => $request->sessionId,
        ]);

        $actor = $this->accounts->actor($request->actorId);
        $user = $this->accounts->managedAccount($actor, $request->userId);

        if (!$this->sessions->revoke($user, $request->sessionId)) {
            throw BusinessLogicException::notFound('Session', $request->sessionId);
        }

        $this->auditTrail->record(
            AuditAction::SessionsRevoked,
            $actor,
            $user,
            ['revoked_sessions' => 1],
            flush: true,
        );

        return RevokeUserSessionResponse::success(
            userId: (int) $user->getId(),
            sessionId: $request->sessionId,
            message: $this->translator->trans('User session revoked successfully'),
        );
    }
}
