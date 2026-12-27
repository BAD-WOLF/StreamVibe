<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\DTO\Shared\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * O estado do par de chaves do JWT. O conteúdo das chaves nunca sai: só a
 * impressão digital da pública, para comparar com a de outro servidor.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final class JwtKeyPairSummary {
    /**
     * @param string $environment o ambiente que está rodando (dev, prod...)
     * @param string|null $fingerprint SHA-256 da chave pública; null = não dá para ler
     * @param int|null $bits o tamanho da chave RSA
     * @param string|null $updatedAt quando a chave privada foi gravada (ISO 8601)
     * @param string|null $problem KeyPairProblem; null = o par está bom
     * @param bool $writable false = o disco do servidor não deixa trocar por aqui
     */
    public function __construct(
        public private(set) string $environment {
            /**
             * @return string
             */ get => $this->environment;
        },
        public private(set) ?string $fingerprint {
            /**
             * @return string|null
             */ get => $this->fingerprint;
        },
        public private(set) ?int $bits {
            /**
             * @return int|null
             */ get => $this->bits;
        },
        #[SerializedName('updated_at')]
        public private(set) ?string $updatedAt {
            /**
             * @return string|null
             */ get => $this->updatedAt;
        },
        public private(set) ?string $problem {
            /**
             * @return string|null
             */ get => $this->problem;
        },
        public private(set) bool $writable {
            /**
             * @return bool
             */ get => $this->writable;
        },
    ) {
    }
}
