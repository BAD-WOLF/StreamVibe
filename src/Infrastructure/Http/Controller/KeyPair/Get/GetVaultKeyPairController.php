<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\KeyPair\Get;

use App\Application\KeyPair\UseCase\Get\GetVaultKeyPairUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for the vault key pair
 *
 * GET /{_locale}/api/owner/vault-keys  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[AsController]
final class GetVaultKeyPairController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\KeyPair\UseCase\Get\GetVaultKeyPairUseCase $getVaultKeyPairUseCase
     */
    public function __construct(
        private readonly GetVaultKeyPairUseCase $getVaultKeyPairUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        $response = $this->getVaultKeyPairUseCase->execute();

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
