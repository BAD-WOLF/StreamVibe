<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Account\Sessions\List;

use App\Application\Account\DTO\Sessions\List\Request\ListOwnSessionsRequest;
use App\Application\Account\UseCase\Sessions\List\ListOwnSessionsUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\CurrentSession;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for the open sessions of the logged-in user
 *
 * GET /{_locale}/api/me/sessions  (exige JWT)
 *
 * Passa ao UseCase o usuário do JWT e a sessão de que ele saiu; a rota não tem
 * parâmetro, e não há como pedir por ela as sessões de outra conta.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AsController]
final class ListOwnSessionsController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Account\UseCase\Sessions\List\ListOwnSessionsUseCase $listOwnSessionsUseCase
     */
    public function __construct(
        private readonly ListOwnSessionsUseCase $listOwnSessionsUseCase,
    ) {
    }

    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     * @param \App\Domain\User\Entity\User              $user    o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $response = $this->listOwnSessionsUseCase->execute(
            new ListOwnSessionsRequest(
                userId: (int) $user->getId(),
                currentSessionId: CurrentSession::idOf($request),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
