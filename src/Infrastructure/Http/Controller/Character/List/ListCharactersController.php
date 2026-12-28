<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Character\List;

use App\Application\Character\UseCase\List\ListCharactersUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for the characters of the front
 *
 * GET /{_locale}/api/characters  (public)
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AsController]
final class ListCharactersController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Character\UseCase\List\ListCharactersUseCase $listCharactersUseCase
     */
    public function __construct(
        private readonly ListCharactersUseCase $listCharactersUseCase,
    ) {
    }

    /**
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(): JsonResponse
    {
        return $this->mapToJsonResponse(dto: $this->listCharactersUseCase->execute(), status: 200);
    }
}
