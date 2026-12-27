<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Get\Model;

use App\Application\KeyPair\DTO\Get\Response\GetVaultKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/owner/vault-keys:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[AutoMapFromDto(GetVaultKeyPairResponse::class)]
final readonly class GetVaultKeyPairOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Get\Response\GetVaultKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public GetVaultKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
