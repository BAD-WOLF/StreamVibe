<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Shared;

use SensitiveParameter;

/**
 * Um par já conferido, pronto para gravar: as chaves em bytes, como o Sodium
 * as usa. Só anda entre a porta e o UseCase; nunca vai para uma resposta nem
 * para o log.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final readonly class VaultKeyPair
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
