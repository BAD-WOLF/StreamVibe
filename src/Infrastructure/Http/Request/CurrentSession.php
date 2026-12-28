<?php

declare(strict_types = 1);

namespace App\Infrastructure\Http\Request;

use App\Infrastructure\Security\AccessTokenSessionListener;
use Symfony\Component\HttpFoundation\Request;

/**
 * A sessão de quem está pedindo: o número que o access token leva e que o
 * AccessTokenSessionListener conferiu.
 *
 * NOTA (dez/2026): criado com as rotas das próprias sessões.
 */
final class CurrentSession
{
    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     *
     * @return int|null null quando o access token não é de uma sessão (os do console)
     */
    public static function idOf(Request $request): ?int
    {
        $sessionId = $request->attributes->get(AccessTokenSessionListener::REQUEST_ATTRIBUTE);

        return is_int($sessionId) ? $sessionId : null;
    }
}
