<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\Upload\Model;

use App\Application\Character\DTO\Upload\Response\UploadCharactersResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/characters:
 *
 *     {"success": true, "data": {...}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AutoMapFromDto(UploadCharactersResponse::class)]
final readonly class UploadCharactersOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Character\DTO\Upload\Response\UploadCharactersResponse $data
     * @param string|null $message
     */
    public function __construct(
        public UploadCharactersResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
