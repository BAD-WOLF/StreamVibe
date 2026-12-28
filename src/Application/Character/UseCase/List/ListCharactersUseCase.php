<?php

declare(strict_types = 1);

namespace App\Application\Character\UseCase\List;

use App\Application\Character\DTO\List\Response\ListCharactersResponse;
use App\Application\Character\Port\CharacterStoreInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * As personagens guardadas (GET /characters, pública: elas aparecem também no login).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class ListCharactersUseCase
{
    /**
     * @param \App\Application\Character\Port\CharacterStoreInterface $store
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private CharacterStoreInterface $store,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\Character\DTO\List\Response\ListCharactersResponse
     */
    public function execute(): ListCharactersResponse
    {
        return ListCharactersResponse::success(
            characters: $this->store->names(),
            message: $this->translator->trans('Characters retrieved successfully'),
        );
    }
}
