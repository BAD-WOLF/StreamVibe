<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\DTO\Upload\Request;

use SensitiveParameter;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do UploadVaultKeyPairUseCase (POST /owner/vault-keys/upload).
 * Corpo: {"password": "...", "private_key": "<?php ...", "public_key": "<?php ..."}
 *
 * - actorId e ip: o owner (usuário do JWT) e de onde ele vem — nunca do corpo;
 * - password: a senha da conta do owner. Um token roubado não basta para
 *   trocar as chaves.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final class UploadVaultKeyPairRequest {
    /**
     * @param int $actorId
     * @param string $ip
     * @param string|null $password
     * @param string|null $privateKey o conteúdo do *.decrypt.private.php, ou base64
     * @param string|null $publicKey o conteúdo do *.encrypt.public.php, ou base64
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
        #[SensitiveParameter]
        #[Assert\NotBlank(message: 'Private key is required')]
        #[Assert\Length(max: 16384, maxMessage: 'Private key is too long')]
        #[SerializedName('private_key')]
        public private(set) ?string $privateKey {
            /**
             * @return string|null
             */ get => $this->privateKey;
        },
        #[Assert\NotBlank(message: 'Public key is required')]
        #[Assert\Length(max: 16384, maxMessage: 'Public key is too long')]
        #[SerializedName('public_key')]
        public private(set) ?string $publicKey {
            /**
             * @return string|null
             */ get => $this->publicKey;
        },
    ) {
    }
}
