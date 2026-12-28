<?php

declare(strict_types = 1);

namespace App\Application\Character\DTO\List\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do ListCharactersUseCase (GET /characters).
 *
 *     {"characters": ["3f9a...c1.webp", ...]}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class ListCharactersResponse
{
    /**
     * @param list<string> $characters o nome de cada imagem, para GET /characters/{name}
     * @param string|null $message
     */
    public function __construct(
        public private(set) array $characters {
            /**
             * @return list<string>
             */ get => $this->characters;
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
     * @param list<string> $characters o nome de cada imagem, para GET /characters/{name}
     * @param string|null $message
     *
     * @return self
     */
    public static function success(array $characters, ?string $message = null): self
    {
        return new self(characters: $characters, message: $message);
    }
}
