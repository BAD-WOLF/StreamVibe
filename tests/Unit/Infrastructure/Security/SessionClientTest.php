<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Infrastructure\Security\SessionClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * SessionClient: o IP e o navegador de um login. O User-Agent vem de fora, e
 * nada que ele traga pode fazer o login falhar ao gravar.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final class SessionClientTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function userAgentProvider(): iterable
    {
        yield 'a browser' => ['Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0', 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0'];
        yield 'none' => [null, null];
        yield 'only spaces' => ["  \t ", null];
        yield 'control characters' => ["Fire\x00fox\r\n 140", 'Fire fox 140'];
        yield 'accents' => ['Navegação', 'Navegação'];
        yield 'invalid UTF-8' => ["Fox\xff\xfe", 'Fox??'];
        yield 'too long' => [str_repeat('ã', 300), str_repeat('ã', 255)];
    }

    #[DataProvider('userAgentProvider')]
    public function testTheUserAgentFitsTheDatabase(?string $header, ?string $expected): void
    {
        $request = Request::create('/api/login_check', 'POST', server: ['REMOTE_ADDR' => '203.0.113.10']);
        $request->headers->remove('User-Agent');

        if ($header !== null) {
            $request->headers->set('User-Agent', $header);
        }

        $client = SessionClient::fromRequest($request);

        self::assertSame('203.0.113.10', $client->ip);
        self::assertSame($expected, $client->userAgent);
    }
}
