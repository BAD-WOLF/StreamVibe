<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\KeyPair\Generate;

use App\Application\KeyPair\DTO\Generate\Request\GenerateJwtKeyPairRequest;
use App\Application\KeyPair\UseCase\Generate\GenerateJwtKeyPairUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\JsonBody;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for the JWT key pair
 *
 * POST /{_locale}/api/owner/jwt-keys/generate  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[AsController]
final class GenerateJwtKeyPairController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\KeyPair\UseCase\Generate\GenerateJwtKeyPairUseCase $generateJwtKeyPairUseCase
     */
    public function __construct(
        private readonly GenerateJwtKeyPairUseCase $generateJwtKeyPairUseCase,
    ) {
    }

    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     * @param \App\Domain\User\Entity\User $owner o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(Request $request, #[CurrentUser] User $owner): JsonResponse
    {
        $body = JsonBody::fromRequest($request);

        $response = $this->generateJwtKeyPairUseCase->execute(
            new GenerateJwtKeyPairRequest(
                actorId: (int) $owner->getId(),
                ip: (string) $request->getClientIp(),
                password: $body->nullableString("password"),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
