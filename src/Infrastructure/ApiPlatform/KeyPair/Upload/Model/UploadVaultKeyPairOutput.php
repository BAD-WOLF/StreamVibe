<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Upload\Model;

use App\Application\KeyPair\DTO\Upload\Response\UploadVaultKeyPairResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/vault-keys/upload:
 *
 *     {"success": true, "data": {"key_pair": {...}}, "message": "..."}
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[AutoMapFromDto(UploadVaultKeyPairResponse::class)]
final readonly class UploadVaultKeyPairOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\KeyPair\DTO\Upload\Response\UploadVaultKeyPairResponse $data
     * @param string|null $message
     */
    public function __construct(
        public UploadVaultKeyPairResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
