<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Setting;

use App\Infrastructure\Setting\SodiumSettingCipher;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * SodiumSettingCipher: os overrides de segredos no banco só abrem com o
 * mesmo APP_SECRET, e a impressão digital não revela o valor.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SodiumSettingCipherTest extends TestCase
{
    private const string VALUE = 'smtp://mailer:a-mail-password@smtp.example.com:587';

    public function testWhatIsEncryptedOpensWithTheSameAppSecret(): void
    {
        $cipher = new SodiumSettingCipher('first-app-secret');
        $encrypted = $cipher->encrypt(self::VALUE);

        self::assertStringStartsWith('v1:', $encrypted);
        self::assertFalse(str_contains($encrypted, 'a-mail-password'), 'the value is not in the encrypted text');
        self::assertNotSame($encrypted, $cipher->encrypt(self::VALUE), 'a new nonce each time');
        self::assertSame(self::VALUE, $cipher->decrypt($encrypted));
        self::assertSame(self::VALUE, new SodiumSettingCipher('first-app-secret')->decrypt($encrypted));
    }

    public function testAnotherAppSecretDoesNotOpenIt(): void
    {
        $encrypted = new SodiumSettingCipher('first-app-secret')->encrypt(self::VALUE);

        self::assertNull(new SodiumSettingCipher('second-app-secret')->decrypt($encrypted));
    }

    public function testACorruptedValueDoesNotOpen(): void
    {
        $cipher = new SodiumSettingCipher('first-app-secret');
        $encrypted = $cipher->encrypt(self::VALUE);
        $raw = (string) base64_decode(substr($encrypted, 3), true);
        $tampered = 'v1:' . base64_encode(substr($raw, 0, -1) . chr(ord($raw[-1]) ^ 1));

        self::assertNull($cipher->decrypt($tampered));
        self::assertNull($cipher->decrypt('v1:not base64!'));
        self::assertNull($cipher->decrypt('v1:' . base64_encode('short')));
        self::assertNull($cipher->decrypt(self::VALUE), 'a value without the prefix');
    }

    public function testTheFingerprint(): void
    {
        $cipher = new SodiumSettingCipher('first-app-secret');
        $fingerprint = $cipher->fingerprint(self::VALUE);

        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $fingerprint);
        self::assertSame($fingerprint, $cipher->fingerprint(self::VALUE));
        self::assertNotSame($fingerprint, $cipher->fingerprint(self::VALUE . 'x'));
        self::assertNotSame($fingerprint, new SodiumSettingCipher('second-app-secret')->fingerprint(self::VALUE), 'keyed by the APP_SECRET');
        self::assertNotSame(substr(hash('sha256', self::VALUE), 0, 12), $fingerprint, 'not a plain hash');
    }

    /**
     * Sem APP_SECRET não há chave: o erro aparece (o processor da
     * configuração o trata como "sem override"; o painel mostra o 500).
     */
    public function testAnEmptyAppSecretIsAnError(): void
    {
        $cipher = new SodiumSettingCipher('');
        $failures = 0;

        foreach ([
            static fn(): string => $cipher->encrypt(self::VALUE),
            static fn(): ?string => $cipher->decrypt('v1:' . base64_encode(str_repeat('x', 64))),
            static fn(): string => $cipher->fingerprint(self::VALUE),
        ] as $call) {
            try {
                $call();
            } catch (LogicException $exception) {
                self::assertSame('APP_SECRET is empty: the setting overrides cannot be encrypted', $exception->getMessage());
                $failures++;
            }
        }

        self::assertSame(3, $failures);
    }
}
