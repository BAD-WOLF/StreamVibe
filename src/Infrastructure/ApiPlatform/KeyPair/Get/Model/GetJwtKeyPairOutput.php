<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Get\Model;

use App\Application\KeyPair\DTO\Get\Response\GetJwtKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/owner/jwt-keys:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[AutoMapFromDto(GetJwtKeyPairResponse::class)]
final readonly class GetJwtKeyPairOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Get\Response\GetJwtKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public GetJwtKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
