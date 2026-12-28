<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Character\Clear;

use App\Application\Character\DTO\Clear\Request\ClearCharactersRequest;
use App\Application\Character\UseCase\Clear\ClearCharactersUseCase;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Controller for the characters of the front
 *
 * DELETE /{_locale}/api/owner/characters  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AsController]
final class ClearCharactersController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Character\UseCase\Clear\ClearCharactersUseCase $clearCharactersUseCase
     */
    public function __construct(
        private readonly ClearCharactersUseCase $clearCharactersUseCase,
    ) {
    }

    /**
     * @param \App\Domain\User\Entity\User $owner o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(#[CurrentUser] User $owner): JsonResponse
    {
        $response = $this->clearCharactersUseCase->execute(new ClearCharactersRequest(actorId: (int) $owner->getId()));

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
