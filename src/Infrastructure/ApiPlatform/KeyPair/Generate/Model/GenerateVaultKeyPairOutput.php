<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Generate\Model;

use App\Application\KeyPair\DTO\Generate\Response\GenerateVaultKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/vault-keys/generate:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[AutoMapFromDto(GenerateVaultKeyPairResponse::class)]
final readonly class GenerateVaultKeyPairOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Generate\Response\GenerateVaultKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public GenerateVaultKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
