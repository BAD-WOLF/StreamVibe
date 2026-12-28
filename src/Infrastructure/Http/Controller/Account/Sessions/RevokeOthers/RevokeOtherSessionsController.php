<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Account\Sessions\RevokeOthers;

use App\Application\Account\DTO\Sessions\RevokeOthers\Request\RevokeOtherSessionsRequest;
use App\Application\Account\UseCase\Sessions\RevokeOthers\RevokeOtherSessionsUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\CurrentSession;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for ending every other session of the logged-in user
 *
 * DELETE /{_locale}/api/me/sessions  (exige JWT)
 *
 * Passa ao UseCase o usuário do JWT e a sessão de que ele saiu, que é a que fica.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AsController]
final class RevokeOtherSessionsController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Account\UseCase\Sessions\RevokeOthers\RevokeOtherSessionsUseCase $revokeOtherSessionsUseCase
     */
    public function __construct(
        private readonly RevokeOtherSessionsUseCase $revokeOtherSessionsUseCase,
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
        $response = $this->revokeOtherSessionsUseCase->execute(
            new RevokeOtherSessionsRequest(
                userId: (int) $user->getId(),
                currentSessionId: CurrentSession::idOf($request),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
