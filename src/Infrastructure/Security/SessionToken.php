<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

/**
 * O que um refresh token com a assinatura certa diz: de qual sessão ele é e
 * em qual troca foi emitido.
 *
 * NOTA (dez/2026): criado com o RefreshTokenCodec.
 */
final readonly class SessionToken {
    /**
     * @param string $sessionCode o código da sessão (RefreshToken::getRefreshToken())
     * @param int    $generation  o número da troca (RefreshToken::$generation)
     */
    public function __construct(
        public string $sessionCode,
        public int $generation,
    ) {
    }
}
