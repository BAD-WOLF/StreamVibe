<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\KeyPair\Get;

use App\Application\KeyPair\UseCase\Get\GetJwtKeyPairUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for the JWT key pair
 *
 * GET /{_locale}/api/owner/jwt-keys  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[AsController]
final class GetJwtKeyPairController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\KeyPair\UseCase\Get\GetJwtKeyPairUseCase $getJwtKeyPairUseCase
     */
    public function __construct(
        private readonly GetJwtKeyPairUseCase $getJwtKeyPairUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        $response = $this->getJwtKeyPairUseCase->execute();

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
