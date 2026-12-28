<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\DTO\Generate\Response;

use App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do GenerateVaultKeyPairUseCase (POST /owner/vault-keys/generate).
 *
 *     {"key_pair": {"environment": "prod", "fingerprint": "3f:a1:...", "secrets": 3, ...}}
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final class GenerateVaultKeyPairResponse
{
    /**
     * @param \App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary $keyPair
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('key_pair')]
        public private(set) VaultKeyPairSummary $keyPair {
            /**
             * @return \App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary
             */ get => $this->keyPair;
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
     * @param \App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary $keyPair
     * @param string|null $message
     *
     * @return self
     */
    public static function success(VaultKeyPairSummary $keyPair, ?string $message = null): self
    {
        return new self(keyPair: $keyPair, message: $message);
    }
}
