<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Character\Image;

use App\Application\Character\UseCase\Image\GetCharacterImageUseCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for the characters of the front
 *
 * GET /{_locale}/api/characters/{name}  (public)
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AsController]
final class GetCharacterImageController extends AbstractController
{
    /**
     * @param \App\Application\Character\UseCase\Image\GetCharacterImageUseCase $getCharacterImageUseCase
     */
    public function __construct(
        private readonly GetCharacterImageUseCase $getCharacterImageUseCase,
    ) {
    }

    /**
     * @param string $name
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     *
     * @psalm-taint-source input $name
     */
    public function __invoke(string $name): BinaryFileResponse
    {
        $response = new BinaryFileResponse($this->getCharacterImageUseCase->execute($name), headers: ['Content-Type' => 'image/webp']);

        // O nome sai do conteúdo: a imagem de um nome nunca muda.
        return $response->setMaxAge(31536000)->setImmutable();
    }
}
