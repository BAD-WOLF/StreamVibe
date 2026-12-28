<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Admin\User\Session;

use App\Application\Admin\DTO\User\Session\Request\RevokeUserSessionRequest;
use App\Application\Admin\UseCase\User\Session\RevokeUserSessionUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for ending one session of an account
 *
 * DELETE /{_locale}/api/admin/users/{userId}/sessions/{sessionId}  (ROLE_ADMIN)
 *
 * Informa ao UseCase a conta e a sessão (URL) e quem está pedindo (o usuário
 * do JWT); quem pode o quê é regra do UseCase (UserAdministrationPolicy).
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[AsController]
final class RevokeUserSessionController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Admin\UseCase\User\Session\RevokeUserSessionUseCase $revokeUserSessionUseCase
     */
    public function __construct(
        private readonly RevokeUserSessionUseCase $revokeUserSessionUseCase,
    ) {
    }

    /**
     * @param int                          $userId    a conta (URL)
     * @param int                          $sessionId a sessão (URL)
     * @param \App\Domain\User\Entity\User $admin     o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(
        int $userId,
        int $sessionId,
        #[CurrentUser] User $admin,
    ): JsonResponse {
        $response = $this->revokeUserSessionUseCase->execute(
            new RevokeUserSessionRequest(
                userId: $userId,
                sessionId: $sessionId,
                actorId: (int) $admin->getId(),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
