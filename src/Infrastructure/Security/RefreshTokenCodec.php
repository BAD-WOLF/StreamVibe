<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use LogicException;

/**
 * O refresh token que vai no cookie: "código.número.assinatura" — o código
 * da sessão (32 caracteres hex, sorteados no login), o número da troca e o
 * HMAC-SHA384 dos dois.
 *
 * - O banco só tem o código e o número (RefreshToken): sem o APP_SECRET, não
 *   dá para montar um token com o que está lá.
 * - O mesmo código e o mesmo número dão sempre o mesmo token: duas abas que
 *   renovam ao mesmo tempo recebem o mesmo, e tanto faz qual resposta o
 *   navegador guarda por último.
 * - Trocar o APP_SECRET encerra todas as sessões (as assinaturas deixam de
 *   conferir).
 *
 * A chave é derivada do APP_SECRET (HKDF-SHA256, só para esta finalidade),
 * como no SodiumSettingCipher.
 *
 * NOTA (dez/2026): criado com a troca de token que aguenta várias abas.
 */
final readonly class RefreshTokenCodec
{
    private const int SESSION_CODE_BYTES = 16;

    private const string FORMAT = '/^(?<code>[0-9a-f]{32})\.(?<generation>[1-9][0-9]{0,8})\.(?<signature>[0-9a-f]{96})$/D';

    /**
     * @param string $appSecret %env(APP_SECRET)%
     */
    public function __construct(
        #[\SensitiveParameter]
        private string $appSecret,
    ) {
    }

    /**
     * O código de uma sessão nova.
     *
     * @return string
     */
    public function newSessionCode(): string
    {
        return bin2hex(random_bytes(self::SESSION_CODE_BYTES));
    }

    /**
     * O token de uma sessão numa troca.
     *
     * @param string $sessionCode
     * @param int    $generation
     *
     * @return string
     */
    public function write(string $sessionCode, int $generation): string
    {
        return "{$sessionCode}.{$generation}.".$this->sign($sessionCode, $generation);
    }

    /**
     * O que o token diz; null quando a assinatura não confere (ou não é um token).
     *
     * @param string $token
     *
     * @return \App\Infrastructure\Security\SessionToken|null
     */
    public function read(#[\SensitiveParameter] string $token): ?SessionToken
    {
        if (preg_match(self::FORMAT, $token, $parts) !== 1) {
            return null;
        }

        $generation = (int) $parts['generation'];

        return hash_equals($this->sign($parts['code'], $generation), $parts['signature'])
            ? new SessionToken($parts['code'], $generation)
            : null;
    }

    /**
     * @param string $sessionCode
     * @param int    $generation
     *
     * @return string
     */
    private function sign(string $sessionCode, int $generation): string
    {
        return hash_hmac('sha384', "{$sessionCode}.{$generation}", $this->key());
    }

    /**
     * @return string
     */
    private function key(): string
    {
        if ($this->appSecret === '') {
            throw new LogicException('APP_SECRET is empty: the refresh tokens cannot be signed');
        }

        return hash_hkdf('sha256', $this->appSecret, 32, 'streamvibe/refresh-token');
    }
}
