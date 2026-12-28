<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\KeyPair;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserValidationException;
use App\Infrastructure\KeyPair\SodiumVaultKeyPairStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Quem cria e lê o cofre aqui é o SodiumVault do próprio Symfony: se o
 * formato dele mudar, estes testes quebram.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final class SodiumVaultKeyPairStoreTest extends TestCase
{
    private const array SECRETS = ['APP_SECRET' => "with \"quotes\", \$dollar and \\ slash", 'TMDB_TOKEN' => 'çãé', 'LONG' => 'a long one '];

    private string $root;

    private string $directory;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/vault-'.bin2hex(random_bytes(6));
        $this->directory = $this->root.'/secrets/dev';
        $vault = new SodiumVault($this->directory);
        $vault->generateKeys();

        foreach (self::SECRETS as $name => $value) {
            $vault->seal($name, $name === 'LONG' ? str_repeat($value, 4096) : $value);
        }
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testTheSummaryOfAHealthyVault(): void
    {
        $summary = $this->store()->summary();

        $this->assertSame(['dev', 3, null, true], [$summary->environment, $summary->secrets, $summary->problem, $summary->writable]);
        $this->assertSame(implode(':', str_split(hash('sha256', $this->key('encrypt.public')), 2)), $summary->fingerprint);
    }

    public function testANewPairKeepsTheValueOfEverySecret(): void
    {
        $store = $this->store();
        $before = $store->summary()->fingerprint;
        $files = $this->files();
        $store->replace($store->generate(), static fn() => null);

        $this->assertNotSame($before, $store->summary()->fingerprint);
        $this->assertNull($store->summary()->problem);
        $this->assertEverySecretOpens();

        $backup = glob($this->root.'/backups/*/*.php') ?: [];
        $this->assertCount(5, $backup, 'both keys and every secret');

        foreach ($backup as $file) {
            $this->assertSame($files[basename($file)], file_get_contents($file));
            $this->assertSame(0600, fileperms($file) & 0777);
        }
    }

    /**
     * Enquanto uma troca não termina, a outra espera, também para ler os segredos.
     */
    public function testOnlyOneChangeHappensAtATime(): void
    {
        $isFree = function (): bool {
            $lock = fopen($this->root.'/backups/.lock', 'c');
            $this->assertIsResource($lock);

            return flock($lock, LOCK_EX | LOCK_NB);
        };

        $store = $this->store();
        $store->replace($store->generate(), fn() => $this->assertFalse($isFree()));

        $this->assertTrue($isFree());
    }

    public function testAFailureBringsEverythingBack(): void
    {
        $files = $this->files();
        $store = $this->store();

        try {
            $store->replace($store->generate(), static fn() => throw new RuntimeException('the audit log failed'));
            $this->fail('Expected the failure to go up');
        } catch (RuntimeException $failure) {
            $this->assertSame('the audit log failed', $failure->getMessage());
        }

        $this->assertSame($files, $this->files());
    }

    public function testAnotherPairIsAcceptedAsFilesOrInBase64(): void
    {
        $other = new SodiumVault($this->root.'/secrets/other');
        $other->generateKeys();
        $private = (string) file_get_contents($this->root.'/secrets/other/other.decrypt.private.php');
        $public = (string) file_get_contents($this->root.'/secrets/other/other.encrypt.public.php');
        $store = $this->store();
        $fromFiles = $store->import($private, $public);
        $fromBase64 = $store->import(base64_encode($fromFiles->privateKey), base64_encode($fromFiles->publicKey));

        $this->assertEquals($fromFiles, $fromBase64);
        $store->replace($fromFiles, static fn() => null);
        $this->assertEverySecretOpens();
    }

    public function testTheMissingPrivateKeyIsPutBack(): void
    {
        $private = (string) file_get_contents($this->path('decrypt.private'));
        $public = (string) file_get_contents($this->path('encrypt.public'));
        unlink($this->path('decrypt.private'));
        $store = $this->store();
        $this->assertSame('missing', $store->summary()->problem);

        $store->replace($store->import($private, $public), static fn() => null);

        $this->assertNull($store->summary()->problem);
        $this->assertEverySecretOpens();
    }

    public function testASecretThatWouldBeLostStopsTheChange(): void
    {
        unlink($this->path('decrypt.private'));
        $files = $this->files();
        $store = $this->store();

        try {
            $store->replace($store->generate(), static fn() => null);
            $this->fail('Expected a conflict');
        } catch (BusinessLogicException $exception) {
            $this->assertSame(409, $exception->getCode());
        }

        $this->assertSame($files, $this->files());
    }

    public function testWhatIsWrongIsNamed(): void
    {
        $pair = sodium_crypto_box_keypair();
        $good = (string) file_get_contents($this->path('encrypt.public'));

        file_put_contents($this->path('encrypt.public'), '<?php return 1;');
        $this->assertSame('invalid', $this->store()->summary()->problem);

        file_put_contents($this->path('encrypt.public'), $this->export(sodium_crypto_box_publickey($pair)));
        $this->assertSame('mismatch', $this->store()->summary()->problem);

        file_put_contents($this->path('decrypt.private'), $this->export($pair));
        $this->assertSame('unreadable', $this->store()->summary()->problem);

        file_put_contents($this->path('encrypt.public'), $good);
        $this->assertSame('mismatch', $this->store()->summary()->problem);
    }

    public function testAnUploadedFileIsNeverRun(): void
    {
        $marker = $this->root.'/ran';
        $public = (string) file_get_contents($this->path('encrypt.public'));

        foreach ([
            "<?php touch('{$marker}'); return \"abc\";",
            "<?php return \"{\$x}\" . touch('{$marker}');",
            '<?php // x'."\n".'return "\x3F"; ?><?= 1;',
            '-----BEGIN PUBLIC KEY-----',
        ] as $content) {
            try {
                $this->store()->import($content, $public);
                $this->fail('Expected a refusal');
            } catch (UserValidationException) {
                $this->assertFileDoesNotExist($marker);
            }
        }
    }

    public function testTwoKeysThatAreNotAPairAreRefused(): void
    {
        $this->expectException(UserValidationException::class);
        $this->store()->import(
            base64_encode(sodium_crypto_box_keypair()),
            base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair())),
        );
    }

    public function testAKeyFromTheEnvironmentIsUsedAndNotChangedHere(): void
    {
        $key = $this->key('decrypt.private');
        unlink($this->path('decrypt.private'));
        $summary = $this->store($key)->summary();

        $this->assertSame([null, false], [$summary->problem, $summary->writable]);
    }

    /**
     * Lidos pelo Symfony, como a aplicação faz.
     */
    private function assertEverySecretOpens(): void
    {
        $this->assertEquals(
            ['LONG' => str_repeat(self::SECRETS['LONG'], 4096)] + self::SECRETS,
            new SodiumVault($this->directory)->list(true),
        );
    }

    private function store(?string $decryptionKey = null): SodiumVaultKeyPairStore
    {
        return new SodiumVaultKeyPairStore($this->directory, $this->root.'/backups', new IdentityTranslator(), $decryptionKey);
    }

    private function path(string $name): string
    {
        return $this->directory.'/dev.'.$name.'.php';
    }

    private function key(string $name): string
    {
        return (string) include $this->path($name);
    }

    private function export(string $data): string
    {
        return "<?php // test\n\nreturn \"".str_replace('%', '\x', rawurlencode($data))."\";\n";
    }

    /**
     * @return array<string, string>
     */
    private function files(): array
    {
        $files = [];

        foreach (glob($this->directory.'/*.php') ?: [] as $path) {
            $files[basename($path)] = (string) file_get_contents($path);
        }

        return $files;
    }
}
