<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

/**
 * O que o login e a renovação entregam ao navegador: o número da sessão, que
 * vai no access token, e o refresh token, que vai no cookie.
 *
 * NOTA (dez/2026): criado com o access token ligado à sessão.
 */
final readonly class SessionCredentials
{
    /**
     * @param int    $sessionId    RefreshToken::getId()
     * @param string $refreshToken
     */
    public function __construct(
        public int $sessionId,
        #[\SensitiveParameter]
        public string $refreshToken,
    ) {
    }
}
