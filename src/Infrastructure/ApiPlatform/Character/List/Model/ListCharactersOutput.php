<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\List\Model;

use App\Application\Character\DTO\List\Response\ListCharactersResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/characters:
 *
 *     {"success": true, "data": {...}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AutoMapFromDto(ListCharactersResponse::class)]
final readonly class ListCharactersOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Character\DTO\List\Response\ListCharactersResponse $data
     * @param string|null $message
     */
    public function __construct(
        public ListCharactersResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
