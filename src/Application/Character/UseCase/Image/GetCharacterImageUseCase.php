<?php

declare(strict_types = 1);

namespace App\Application\Character\UseCase\Image;

use App\Application\Character\Port\CharacterStoreInterface;
use App\Domain\Exception\BusinessLogicException;

/**
 * O arquivo de uma personagem (GET /characters/{name}, pública).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class GetCharacterImageUseCase
{
    /**
     * @param \App\Application\Character\Port\CharacterStoreInterface $store
     */
    public function __construct(
        private CharacterStoreInterface $store,
    ) {
    }

    /**
     * @param string $name
     *
     * @return string o caminho do arquivo
     *
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(string $name): string
    {
        return $this->store->path($name) ?? throw BusinessLogicException::notFound('Character', $name);
    }
}
