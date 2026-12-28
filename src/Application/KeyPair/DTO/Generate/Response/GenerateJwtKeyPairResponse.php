<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\DTO\Generate\Response;

use App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do GenerateJwtKeyPairUseCase (POST /owner/jwt-keys/generate).
 *
 *     {"key_pair": {"environment": "prod", "fingerprint": "3f:a1:...", "bits": 4096, ...}}
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final class GenerateJwtKeyPairResponse
{
    /**
     * @param \App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary $keyPair
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('key_pair')]
        public private(set) JwtKeyPairSummary $keyPair {
            /**
             * @return \App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary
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
     * @param \App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary $keyPair
     * @param string|null $message
     *
     * @return self
     */
    public static function success(JwtKeyPairSummary $keyPair, ?string $message = null): self
    {
        return new self(keyPair: $keyPair, message: $message);
    }
}
