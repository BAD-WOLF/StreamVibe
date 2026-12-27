<?php

declare(strict_types = 1);

namespace App\Application\Character\DTO\Clear\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do ClearCharactersUseCase (DELETE /owner/characters): o owner
 * (usuário do JWT).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class ClearCharactersRequest {
    /**
     * @param int $actorId
     */
    public function __construct(
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) int $actorId {
            /**
             * @return int
             */ get => $this->actorId;
        },
    ) {
    }
}
