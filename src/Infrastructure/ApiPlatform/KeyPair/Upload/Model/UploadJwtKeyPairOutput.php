<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Upload\Model;

use App\Application\KeyPair\DTO\Upload\Response\UploadJwtKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/jwt-keys/upload:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[AutoMapFromDto(UploadJwtKeyPairResponse::class)]
final readonly class UploadJwtKeyPairOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Upload\Response\UploadJwtKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public UploadJwtKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
