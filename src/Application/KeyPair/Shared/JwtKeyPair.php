<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Shared;

use SensitiveParameter;

/**
 * Um par já conferido, pronto para gravar: a chave privada em PEM (cifrada
 * com a JWT_PASSPHRASE do ambiente) e a pública. Só anda entre a porta e o
 * UseCase; nunca vai para uma resposta nem para o log.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class JwtKeyPair
{
    /**
     * @param string $privateKey
     * @param string $publicKey
     * @param string $fingerprint a impressão digital da pública
     */
    public function __construct(
        #[SensitiveParameter]
        public string $privateKey,
        public string $publicKey,
        public string $fingerprint,
    ) {
    }
}
