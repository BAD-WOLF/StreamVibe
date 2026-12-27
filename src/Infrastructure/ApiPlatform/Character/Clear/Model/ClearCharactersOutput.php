<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\Clear\Model;

use App\Application\Character\DTO\Clear\Response\ClearCharactersResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de DELETE /{_locale}/api/owner/characters:
 *
 *     {"success": true, "data": {...}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AutoMapFromDto(ClearCharactersResponse::class)]
final readonly class ClearCharactersOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Character\DTO\Clear\Response\ClearCharactersResponse $data
     * @param string|null $message
     */
    public function __construct(
        public ClearCharactersResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
