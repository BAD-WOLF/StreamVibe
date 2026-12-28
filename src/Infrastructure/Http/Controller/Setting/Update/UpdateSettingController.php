<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Setting\Update;

use App\Application\Setting\DTO\Update\Request\UpdateSettingRequest;
use App\Application\Setting\UseCase\Update\UpdateSettingUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\JsonBody;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for overriding a setting
 *
 * POST /{_locale}/api/owner/settings/{name}  (ROLE_OWNER)
 *
 * Corpo: {"value": "..."} (JsonBody). Informa ao UseCase também a Origin
 * da requisição e se ela chegou por HTTPS: ele não deixa gravar um valor
 * que tranque o painel (CORS_ALLOW_ORIGIN, JWT_REFRESH_COOKIE_SECURE).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AsController]
final class UpdateSettingController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Setting\UseCase\Update\UpdateSettingUseCase $updateSettingUseCase
     */
    public function __construct(
        private readonly UpdateSettingUseCase $updateSettingUseCase,
    ) {
    }

    /**
     * @param string                                    $name    a variável (URL)
     * @param \Symfony\Component\HttpFoundation\Request $request
     * @param \App\Domain\User\Entity\User              $owner   o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     *
     * @psalm-taint-source input $name
     */
    public function __invoke(
        string $name,
        Request $request,
        #[CurrentUser] User $owner,
    ): JsonResponse {
        $body = JsonBody::fromRequest($request);

        $response = $this->updateSettingUseCase->execute(
            new UpdateSettingRequest(
                name: $name,
                actorId: (int) $owner->getId(),
                value: $body->nullableString("value"),
                origin: $request->headers->get("Origin"),
                secure: $request->isSecure(),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
