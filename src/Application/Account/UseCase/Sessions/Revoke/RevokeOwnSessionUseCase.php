<?php

declare(strict_types = 1);

namespace App\Application\Account\UseCase\Sessions\Revoke;

use App\Application\Account\DTO\Sessions\Revoke\Request\RevokeOwnSessionRequest;
use App\Application\Account\DTO\Sessions\Revoke\Response\RevokeOwnSessionResponse;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Encerra uma sessão da conta de quem está logado (DELETE
 * /me/sessions/{sessionId}): aquele navegador sai na hora. Encerrar a própria é o
 * mesmo que sair.
 *
 * 404 quando a conta não tem essa sessão: a de outra pessoa, ou uma que já acabou.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final readonly class RevokeOwnSessionUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface            $userRepository
     * @param \App\Application\Authentication\Port\UserSessionsInterface     $sessions
     * @param \App\Application\Shared\RequestValidator                       $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface             $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private UserSessionsInterface $sessions,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Account\DTO\Sessions\Revoke\Request\RevokeOwnSessionRequest $request
     *
     * @return \App\Application\Account\DTO\Sessions\Revoke\Response\RevokeOwnSessionResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(RevokeOwnSessionRequest $request): RevokeOwnSessionResponse
    {
        $this->requestValidator->validate($request, 'own_revoke_session_request', [
            'user_id' => $request->userId,
            'session_id' => $request->sessionId,
        ]);

        $user = $this->userRepository->findById($request->userId)
            ?? throw UserNotFoundException::withId($request->userId);

        if (!$this->sessions->revoke($user, $request->sessionId)) {
            throw BusinessLogicException::notFound('Session', $request->sessionId);
        }

        return RevokeOwnSessionResponse::success(
            sessionId: $request->sessionId,
            message: $this->translator->trans('Session ended successfully'),
        );
    }
}
