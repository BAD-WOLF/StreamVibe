<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Generate\Model;

use App\Application\KeyPair\DTO\Generate\Response\GenerateJwtKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/jwt-keys/generate:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[AutoMapFromDto(GenerateJwtKeyPairResponse::class)]
final readonly class GenerateJwtKeyPairOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Generate\Response\GenerateJwtKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public GenerateJwtKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
