<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\KeyPair\Upload;

use App\Application\KeyPair\DTO\Upload\Request\UploadVaultKeyPairRequest;
use App\Application\KeyPair\UseCase\Upload\UploadVaultKeyPairUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\JsonBody;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for the vault key pair
 *
 * POST /{_locale}/api/owner/vault-keys/upload  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[AsController]
final class UploadVaultKeyPairController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\KeyPair\UseCase\Upload\UploadVaultKeyPairUseCase $uploadVaultKeyPairUseCase
     */
    public function __construct(
        private readonly UploadVaultKeyPairUseCase $uploadVaultKeyPairUseCase,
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

        $response = $this->uploadVaultKeyPairUseCase->execute(
            new UploadVaultKeyPairRequest(
                actorId: (int) $owner->getId(),
                ip: (string) $request->getClientIp(),
                password: $body->nullableString("password"),
                privateKey: $body->nullableString("private_key"),
                publicKey: $body->nullableString("public_key"),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
