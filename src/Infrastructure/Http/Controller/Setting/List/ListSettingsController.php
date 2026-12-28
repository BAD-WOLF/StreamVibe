<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Setting\List;

use App\Application\Setting\UseCase\List\ListSettingsUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for listing the settings
 *
 * GET /{_locale}/api/owner/settings  (ROLE_OWNER)
 *
 * Sem parâmetros: o UseCase lê o catálogo, os overrides e o ambiente.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AsController]
final class ListSettingsController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Setting\UseCase\List\ListSettingsUseCase $listSettingsUseCase
     */
    public function __construct(
        private readonly ListSettingsUseCase $listSettingsUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        $response = $this->listSettingsUseCase->execute();

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
