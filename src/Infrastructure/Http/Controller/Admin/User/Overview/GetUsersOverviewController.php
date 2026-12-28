<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Admin\User\Overview;

use App\Application\Admin\UseCase\User\Overview\GetUsersOverviewUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for counting the accounts
 *
 * GET /{_locale}/api/admin/users/overview  (ROLE_ADMIN)
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[AsController]
final class GetUsersOverviewController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Admin\UseCase\User\Overview\GetUsersOverviewUseCase $getUsersOverviewUseCase
     */
    public function __construct(
        private readonly GetUsersOverviewUseCase $getUsersOverviewUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        $response = $this->getUsersOverviewUseCase->execute();

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
