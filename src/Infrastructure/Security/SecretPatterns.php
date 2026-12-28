<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

/**
 * Troca por "***" o que tem cara de segredo num texto: chave privada PEM,
 * senha numa URL, header Authorization (Bearer/Basic), JWT, o código do link
 * de troca de senha, e chave=valor ou "chave": "valor" quando a chave fala em
 * password, passphrase, secret, signature, token ou api key.
 *
 * NOTA (dez/2026): saiu do SecretMasker, que ainda esconde os segredos da
 * aplicação pelo valor. Só a forma dá para conferir em qualquer lugar: o log
 * (FileLogger) nasce antes do banco, de onde vem parte daqueles valores.
 */
final class SecretPatterns
{
    public const string MASK = '***';

    /**
     * Padrão => troca, na ordem: o PEM primeiro (um bloco de várias linhas
     * vira uma linha só), depois o que vem dentro de URLs e headers, e por
     * fim os pares chave/valor.
     */
    private const array PATTERNS = [
        '/-----BEGIN ((?:[A-Z0-9]+ )*PRIVATE KEY)-----.*?-----END \1-----/s' => '-----BEGIN $1-----***-----END $1-----',
        '~([a-z][a-z0-9+.-]*://[^:/@\s"\'<>]*):[^@/\s"\'<>]+@~i' => '$1:***@',
        '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i' => '$1 ***',
        '/\beyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]+/' => '***',
        // o endereço da página (/auth/repassword/{código}) e o da API
        '~\b(repassword\\\\?/|reset-password\\\\?/status\\\\?/)[^\s"\'?#&/\\\\]+~i' => '$1***',
        '/("[^"]*(?:password|passwd|passphrase|secret|signature|token|api[_-]?key)[^"]*"\s*:\s*)"(?:[^"\\\\]|\\\\.)*"/i' => '$1"***"',
        '/\b([\w.-]*(?:password|passwd|passphrase|secret|signature|token|api[_-]?key)[\w.-]*=)[^\s&"\',;]+/i' => '$1***',
    ];

    /**
     * @param string $text
     *
     * @return string
     */
    public static function hide(string $text): string
    {
        foreach (self::PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }
}
