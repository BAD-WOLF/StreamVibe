<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Setting\Reset;

use App\Application\Setting\DTO\Reset\Request\ResetSettingRequest;
use App\Application\Setting\UseCase\Reset\ResetSettingUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for removing the override of a setting
 *
 * DELETE /{_locale}/api/owner/settings/{name}  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AsController]
final class ResetSettingController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Setting\UseCase\Reset\ResetSettingUseCase $resetSettingUseCase
     */
    public function __construct(
        private readonly ResetSettingUseCase $resetSettingUseCase,
    ) {
    }

    /**
     * @param string                       $name  a variável (URL)
     * @param \App\Domain\User\Entity\User $owner o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     *
     * @psalm-taint-source input $name
     */
    public function __invoke(
        string $name,
        #[CurrentUser] User $owner,
    ): JsonResponse {
        $response = $this->resetSettingUseCase->execute(
            new ResetSettingRequest(
                name: $name,
                actorId: (int) $owner->getId(),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
