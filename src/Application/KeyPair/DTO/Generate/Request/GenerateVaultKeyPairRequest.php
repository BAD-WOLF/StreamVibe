<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\DTO\Generate\Request;

use SensitiveParameter;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do GenerateVaultKeyPairUseCase (POST /owner/vault-keys/generate).
 * Corpo: {"password": "..."}
 *
 * - actorId e ip: o owner (usuário do JWT) e de onde ele vem — nunca do corpo;
 * - password: a senha da conta do owner. Um token roubado não basta para
 *   trocar as chaves.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final class GenerateVaultKeyPairRequest {
    /**
     * @param int $actorId
     * @param string $ip
     * @param string|null $password
     */
    public function __construct(
        #[Ignore]
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) int $actorId {
            /**
             * @return int
             */ get => $this->actorId;
        },
        #[Ignore]
        public private(set) string $ip {
            /**
             * @return string
             */ get => $this->ip;
        },
        #[SensitiveParameter]
        #[Assert\NotBlank(message: 'Your password is required to change the keys')]
        #[Assert\Length(max: 4096)]
        public private(set) ?string $password {
            /**
             * @return string|null
             */ get => $this->password;
        },
    ) {
    }
}
