<?php

declare(strict_types = 1);

namespace App\Application\Account\UseCase\Sessions\List;

use App\Application\Account\DTO\Sessions\List\Request\ListOwnSessionsRequest;
use App\Application\Account\DTO\Sessions\List\Response\ListOwnSessionsResponse;
use App\Application\Authentication\DTO\Shared\Response\Model\SessionSummary;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Os navegadores em que a conta de quem está logado está aberta (GET /me/sessions):
 * de onde e quando cada um entrou, e qual é o de quem está pedindo.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2: só um admin via as sessões
 * de uma conta.
 */
final readonly class ListOwnSessionsUseCase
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
     * @param \App\Application\Account\DTO\Sessions\List\Request\ListOwnSessionsRequest $request
     *
     * @return \App\Application\Account\DTO\Sessions\List\Response\ListOwnSessionsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     */
    public function execute(ListOwnSessionsRequest $request): ListOwnSessionsResponse
    {
        $this->requestValidator->validate($request, 'own_sessions_request', ['user_id' => $request->userId]);

        $user = $this->userRepository->findById($request->userId)
            ?? throw UserNotFoundException::withId($request->userId);

        return ListOwnSessionsResponse::success(
            current: $request->currentSessionId,
            sessions: array_map(SessionSummary::of(...), $this->sessions->activeOf($user)),
            message: $this->translator->trans('Sessions retrieved successfully'),
        );
    }
}
