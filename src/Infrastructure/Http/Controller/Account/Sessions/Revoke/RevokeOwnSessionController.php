<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Account\Sessions\Revoke;

use App\Application\Account\DTO\Sessions\Revoke\Request\RevokeOwnSessionRequest;
use App\Application\Account\UseCase\Sessions\Revoke\RevokeOwnSessionUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for ending one session of the logged-in user
 *
 * DELETE /{_locale}/api/me/sessions/{sessionId}  (exige JWT)
 *
 * Informa ao UseCase a sessão (URL) e o usuário do JWT: só uma sessão dele é encerrada.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AsController]
final class RevokeOwnSessionController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Account\UseCase\Sessions\Revoke\RevokeOwnSessionUseCase $revokeOwnSessionUseCase
     */
    public function __construct(
        private readonly RevokeOwnSessionUseCase $revokeOwnSessionUseCase,
    ) {
    }

    /**
     * @param int                          $sessionId a sessão (URL)
     * @param \App\Domain\User\Entity\User $user      o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(int $sessionId, #[CurrentUser] User $user): JsonResponse
    {
        $response = $this->revokeOwnSessionUseCase->execute(
            new RevokeOwnSessionRequest(
                userId: (int) $user->getId(),
                sessionId: $sessionId,
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
