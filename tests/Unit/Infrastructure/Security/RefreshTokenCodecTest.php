<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Infrastructure\Security\RefreshTokenCodec;
use App\Infrastructure\Security\SessionToken;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * RefreshTokenCodec: o token do cookie diz a sessão e a troca, e só vale com
 * a assinatura feita com o APP_SECRET.
 *
 * NOTA (dez/2026): criado com a troca de token que aguenta várias abas.
 */
final class RefreshTokenCodecTest extends TestCase
{
    private const string SESSION_CODE = '0123456789abcdef0123456789abcdef';

    private RefreshTokenCodec $codec;

    protected function setUp(): void
    {
        $this->codec = new RefreshTokenCodec('an-app-secret');
    }

    public function testATokenIsReadBack(): void
    {
        $token = $this->codec->write(self::SESSION_CODE, 12);

        self::assertStringStartsWith(self::SESSION_CODE . '.12.', $token);
        self::assertEquals(new SessionToken(self::SESSION_CODE, 12), $this->codec->read($token));
    }

    /**
     * Duas abas na mesma troca recebem o mesmo token.
     */
    public function testTheSameRotationAlwaysGivesTheSameToken(): void
    {
        self::assertSame(
            $this->codec->write(self::SESSION_CODE, 3),
            new RefreshTokenCodec('an-app-secret')->write(self::SESSION_CODE, 3),
        );
        self::assertNotSame($this->codec->write(self::SESSION_CODE, 3), $this->codec->write(self::SESSION_CODE, 4));
    }

    public function testSessionCodesAreRandomAndFitTheToken(): void
    {
        $code = $this->codec->newSessionCode();

        self::assertNotSame($code, $this->codec->newSessionCode());
        self::assertSame($code, $this->codec->read($this->codec->write($code, 1))?->sessionCode);
    }

    public function testATokenSignedWithAnotherAppSecretIsRefused(): void
    {
        self::assertNull($this->codec->read(new RefreshTokenCodec('another-secret')->write(self::SESSION_CODE, 1)));
    }

    /**
     * Quem tem o código da sessão (está no banco) ou um token velho não
     * consegue montar o atual.
     */
    #[DataProvider('forgedTokens')]
    public function testAForgedTokenIsRefused(string $token): void
    {
        self::assertNull($this->codec->read($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forgedTokens(): iterable
    {
        $real = new RefreshTokenCodec('an-app-secret')->write(self::SESSION_CODE, 1);
        [$code, , $signature] = explode('.', $real);

        yield 'empty' => [''];
        yield 'only the session code' => [self::SESSION_CODE];
        yield 'the signature of another rotation' => ["{$code}.2.{$signature}"];
        yield 'another session with the same signature' => [str_repeat('f', 32) . ".1.{$signature}"];
        yield 'without the signature' => ["{$code}.1."];
        yield 'an invented signature' => ["{$code}.1." . str_repeat('0', 96)];
        yield 'the first rotation written another way' => ["{$code}.01.{$signature}"];
        yield 'with a line break at the end' => [$real . "\n"];
        yield 'a number that does not fit' => ["{$code}.99999999999999999999.{$signature}"];
    }

    public function testWithoutAnAppSecretThereIsNoToken(): void
    {
        $this->expectException(LogicException::class);

        new RefreshTokenCodec('')->write(self::SESSION_CODE, 1);
    }
}
