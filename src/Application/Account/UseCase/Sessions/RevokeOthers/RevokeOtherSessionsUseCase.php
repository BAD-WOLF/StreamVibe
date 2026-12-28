<?php

declare(strict_types = 1);

namespace App\Application\Account\UseCase\Sessions\RevokeOthers;

use App\Application\Account\DTO\Sessions\RevokeOthers\Request\RevokeOtherSessionsRequest;
use App\Application\Account\DTO\Sessions\RevokeOthers\Response\RevokeOtherSessionsResponse;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Encerra todas as sessões da conta de quem está logado, menos a dele (DELETE
 * /me/sessions): para quem esqueceu a conta aberta num computador que não é seu.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final readonly class RevokeOtherSessionsUseCase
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
     * @param \App\Application\Account\DTO\Sessions\RevokeOthers\Request\RevokeOtherSessionsRequest $request
     *
     * @return \App\Application\Account\DTO\Sessions\RevokeOthers\Response\RevokeOtherSessionsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     */
    public function execute(RevokeOtherSessionsRequest $request): RevokeOtherSessionsResponse
    {
        $this->requestValidator->validate($request, 'own_revoke_other_sessions_request', ['user_id' => $request->userId]);

        $user = $this->userRepository->findById($request->userId)
            ?? throw UserNotFoundException::withId($request->userId);

        return RevokeOtherSessionsResponse::success(
            revokedSessions: $this->sessions->revokeOthers($user, $request->currentSessionId),
            message: $this->translator->trans('The other sessions ended successfully'),
        );
    }
}
