<?php

declare(strict_types = 1);

namespace App\Application\Character\DTO\Clear\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do ClearCharactersUseCase (DELETE /owner/characters).
 *
 *     {"removed": 214}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class ClearCharactersResponse
{
    /**
     * @param int $removed
     * @param string|null $message
     */
    public function __construct(
        public private(set) int $removed {
            /**
             * @return int
             */ get => $this->removed;
        },
        #[Ignore]
        public private(set) ?string $message = null {
            /**
             * @return string|null
             */ get => $this->message;
        },
    ) {
    }

    /**
     * @param int $removed
     * @param string|null $message
     *
     * @return self
     */
    public static function success(int $removed, ?string $message = null): self
    {
        return new self(removed: $removed, message: $message);
    }
}
