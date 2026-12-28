<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Setting\Front;

use App\Application\Setting\UseCase\Front\GetFrontSettingsUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for the settings of the front
 *
 * GET /{_locale}/api/settings/front  (pública)
 *
 * Sem cache no navegador (Cache-Control: no-store): um override do owner
 * vale na próxima vez que o front abrir.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AsController]
final class GetFrontSettingsController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Setting\UseCase\Front\GetFrontSettingsUseCase $getFrontSettingsUseCase
     */
    public function __construct(
        private readonly GetFrontSettingsUseCase $getFrontSettingsUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        $response = $this->getFrontSettingsUseCase->execute();

        return $this->mapToJsonResponse(dto: $response, status: 200, headers: ["Cache-Control" => "no-store"]);
    }
}
