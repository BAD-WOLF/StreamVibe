<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\KeyPair;

use App\Application\KeyPair\Shared\JwtKeyPair;
use App\Domain\Exception\UserValidationException;
use App\Infrastructure\KeyPair\OpenSslJwtKeyPairStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * O par de chaves do JWT no disco: o estado, a conferência de um par
 * enviado, a troca com cópia do anterior e a volta quando algo falha.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final class OpenSslJwtKeyPairStoreTest extends TestCase
{
    private const string PASSPHRASE = 'environment-passphrase';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/jwt-store-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/keys', 0755, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testWithoutFilesThePairIsMissing(): void
    {
        $summary = $this->store()->summary();

        self::assertSame(['missing', null, null, null, true], [$summary->problem, $summary->fingerprint, $summary->bits, $summary->updatedAt, $summary->writable]);
        self::assertSame('test', $summary->environment);
    }

    public function testAGeneratedPairWorksAndThePreviousOneIsKept(): void
    {
        $store = $this->store();
        $first = $store->generate();
        $store->replace($first, static function (): void {
        });

        $summary = $store->summary();
        self::assertSame([null, $first->fingerprint, 4096], [$summary->problem, $summary->fingerprint, $summary->bits]);
        self::assertNotNull($summary->updatedAt);
        self::assertStringContainsString('ENCRYPTED', $this->file('private.pem'));
        self::assertSame(0600, fileperms($this->directory.'/keys/private.pem') & 0777);
        self::assertSame([], glob($this->directory.'/backups/*') ?: [], 'nothing to keep the first time');

        $firstPrivate = $this->file('private.pem');
        $store->replace($this->import(2048), static function (): void {
        });

        $kept = glob($this->directory.'/backups/*/private.pem') ?: [];
        self::assertCount(1, $kept);
        self::assertSame($firstPrivate, file_get_contents($kept[0]));
        self::assertSame(0600, fileperms($kept[0]) & 0777);
        self::assertSame(['private.pem', 'public.pem'], array_values(array_diff(scandir($this->directory.'/keys') ?: [], ['.', '..'])), 'no temporary file left');
    }

    /**
     * Enquanto uma troca não termina, a outra espera; depois a vez fica livre.
     */
    public function testOnlyOneChangeHappensAtATime(): void
    {
        $store = $this->store();
        $isFree = function (): bool {
            $lock = fopen($this->directory.'/backups/.lock', 'c');
            self::assertIsResource($lock);

            return flock($lock, LOCK_EX | LOCK_NB);
        };

        $store->replace($this->import(2048), static fn() => self::assertFalse($isFree()));

        self::assertTrue($isFree());
    }

    public function testTheFingerprintIsTheSha256OfThePublicKey(): void
    {
        [, $public] = $this->pem(2048);
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $public), true);

        self::assertIsString($der);
        self::assertSame(hash('sha256', $der), str_replace(':', '', $this->import(2048)->fingerprint));
    }

    public function testAnUploadedKeyIsSavedWithThePassphraseOfTheEnvironment(): void
    {
        [$private, $public] = $this->pem(2048, 'another passphrase');
        $keyPair = $this->store()->import($private, $public, 'another passphrase');

        self::assertFalse(@openssl_pkey_get_private($keyPair->privateKey, 'another passphrase'));
        self::assertNotFalse(openssl_pkey_get_private($keyPair->privateKey, self::PASSPHRASE));
    }

    public function testKeysThatDoNotWorkAreRefused(): void
    {
        [$private, $public] = $this->pem(2048);
        [, $otherPublic] = $this->pem(3072);
        [$small, $smallPublic] = $this->pem(1024);
        [$locked, $lockedPublic] = $this->pem(2048, 'secret');
        file_put_contents($this->directory.'/readable.pem', $private);

        $this->assertRefused('private_key', 'not a key', $public);
        $this->assertRefused('private_key', $locked, $lockedPublic);
        $this->assertRefused('private_key', 'file://'.$this->directory.'/readable.pem', $public);
        $this->assertRefused('private_key', $small, $smallPublic);
        $this->assertRefused('public_key', $private, 'not a key');
        $this->assertRefused('public_key', $private, $otherPublic);
        self::assertSame([], glob($this->directory.'/keys/*') ?: []);
    }

    public function testAFailureAfterTheChangeBringsThePreviousPairBack(): void
    {
        $store = $this->store();
        $first = $this->import(2048);
        $store->replace($first, static function (): void {
        });

        try {
            $store->replace($this->import(3072), static fn() => throw new RuntimeException('the audit log failed'));
            self::fail('The failure must reach the caller');
        } catch (RuntimeException $failure) {
            self::assertSame('the audit log failed', $failure->getMessage());
        }

        self::assertSame([null, $first->fingerprint], [$store->summary()->problem, $store->summary()->fingerprint]);
    }

    public function testAFailureInTheFirstChangeLeavesNoFile(): void
    {
        try {
            $this->store()->replace($this->import(2048), static fn() => throw new RuntimeException('failed'));
        } catch (RuntimeException) {
        }

        self::assertSame('missing', $this->store()->summary()->problem);
    }

    public function testItTellsWhatIsWrongWithThePair(): void
    {
        [$private, $public] = $this->pem(2048);
        [, $otherPublic] = $this->pem(3072);
        [$locked, $lockedPublic] = $this->pem(2048, 'secret');

        foreach ([[$private, $public, null], [$private, $otherPublic, 'mismatch'], [$locked, $lockedPublic, 'locked'], [$private, 'broken', 'invalid']] as [$privateFile, $publicFile, $problem]) {
            file_put_contents($this->directory.'/keys/private.pem', $privateFile);
            file_put_contents($this->directory.'/keys/public.pem', $publicFile);
            self::assertSame($problem, $this->store()->summary()->problem);
        }
    }

    public function testAKeyGivenInTheVariableItselfIsReadOnly(): void
    {
        [$private, $public] = $this->pem(2048);
        $summary = new OpenSslJwtKeyPairStore($private, $public, '', 'prod', $this->directory.'/backups', new IdentityTranslator())->summary();

        self::assertSame([null, false, 2048], [$summary->problem, $summary->writable, $summary->bits]);
    }

    private function store(): OpenSslJwtKeyPairStore
    {
        return new OpenSslJwtKeyPairStore(
            $this->directory.'/keys/private.pem',
            $this->directory.'/keys/public.pem',
            self::PASSPHRASE,
            'test',
            $this->directory.'/backups',
            new IdentityTranslator(),
        );
    }

    private function import(int $bits): JwtKeyPair
    {
        return $this->store()->import(...[...$this->pem($bits), null]);
    }

    private function assertRefused(string $field, string $private, string $public): void
    {
        try {
            $this->store()->import($private, $public, null);
            self::fail("Expected {$field} to be refused");
        } catch (UserValidationException $exception) {
            self::assertStringContainsString($field, (string) json_encode($exception->getContext()));
        }
    }

    private function file(string $name): string
    {
        return (string) file_get_contents($this->directory.'/keys/'.$name);
    }

    /**
     * Um par em PEM, o mesmo para o mesmo tamanho e a mesma passphrase.
     *
     * @return array{string, string}
     */
    private function pem(int $bits, ?string $passphrase = null): array
    {
        static $keys = [];

        return $keys[$bits.$passphrase] ??= (static function () use ($bits, $passphrase): array {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $bits]);
            self::assertNotFalse($key);
            openssl_pkey_export($key, $private, $passphrase);
            $details = openssl_pkey_get_details($key);
            self::assertNotFalse($details);

            return [$private, $details['key']];
        })();
    }
}
