<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * De onde uma sessão está sendo usada: o IP e o navegador.
 *
 * O IP é o Request::getClientIp(): atrás de um proxy, ele só é o da pessoa
 * com o proxy configurado como confiável (TRUSTED_PROXIES). O User-Agent é
 * o que o navegador diz de si, e qualquer um escreve o que quiser nele: aqui
 * ele perde o que o banco recusaria (caracteres de controle, UTF-8
 * inválido) e o que passa do tamanho da coluna.
 *
 * NOTA (dez/2026): criado com o detalhe das sessões.
 */
final readonly class SessionClient
{
    private const int MAX_USER_AGENT_LENGTH = 255;

    /**
     * @param string|null $ip
     * @param string|null $userAgent
     */
    public function __construct(
        public ?string $ip,
        public ?string $userAgent,
    ) {
    }

    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     *
     * @return self
     */
    public static function fromRequest(Request $request): self
    {
        $userAgent = trim((string) preg_replace(
            '/[[:cntrl:][:space:]]+/',
            ' ',
            mb_scrub((string) $request->headers->get('User-Agent'), 'UTF-8'),
        ));

        return new self(
            $request->getClientIp(),
            $userAgent === '' ? null : mb_substr($userAgent, 0, self::MAX_USER_AGENT_LENGTH, 'UTF-8'),
        );
    }
}
