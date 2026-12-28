<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Setting;

use App\Application\Setting\Shared\EnvironmentLayer;
use App\Infrastructure\Setting\DotenvEnvironmentReader;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Secrets\AbstractVault;
use Symfony\Component\DependencyInjection\EnvVarLoaderInterface;

/**
 * DotenvEnvironmentReader: as fontes de uma variável na ordem do Symfony —
 * o servidor ganha dos arquivos, .env.<ambiente>.local > .env.<ambiente> >
 * .env.local > .env (ou só o .env.local.php), o cofre com a variável vazia
 * ou ausente, e o padrão por último.
 *
 * Cada teste usa um projeto temporário e variáveis com prefixo próprio, e
 * devolve o ambiente do processo como estava ($_ENV, $_SERVER e o
 * SYMFONY_DOTENV_VARS, que o kernel dos outros testes lê).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class DotenvEnvironmentReaderTest extends TestCase
{
    private string $project;

    /**
     * @var array{env: array<string, mixed>, server: array<string, mixed>}
     */
    private array $saved;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/env-reader-' . bin2hex(random_bytes(6));
        mkdir($this->project);
        $this->saved = ['env' => $_ENV, 'server' => $_SERVER];
    }

    protected function tearDown(): void
    {
        $_ENV = $this->saved['env'];
        $_SERVER = $this->saved['server'];

        foreach (scandir($this->project) ?: [] as $file) {
            if (is_file("{$this->project}/{$file}")) {
                unlink("{$this->project}/{$file}");
            }
        }

        rmdir($this->project);
    }

    public function testTheFilesFromTheStrongestAndTheOneDotenvLoaded(): void
    {
        $this->files([
            '.env' => "SVT_A=base\n",
            '.env.local' => "SVT_A=local\n",
            '.env.dev' => "SVT_A=dev\n",
            '.env.dev.local' => "SVT_A=dev-local\n",
        ]);
        $this->loadedByDotenv(['SVT_A' => 'dev-local']);

        self::assertSame([
            ['.env.dev.local', 'dev-local', true],
            ['.env.dev', 'dev', false],
            ['.env.local', 'local', false],
            ['.env', 'base', false],
        ], $this->layers($this->reader('dev'), 'SVT_A'));
    }

    public function testATestEnvironmentHasNoDotEnvLocal(): void
    {
        $this->files(['.env' => "SVT_A=base\n", '.env.local' => "SVT_A=local\n", '.env.test' => "SVT_A=test\n"]);
        $this->loadedByDotenv(['SVT_A' => 'test']);

        self::assertSame([['.env.test', 'test', true], ['.env', 'base', false]], $this->layers($this->reader('test'), 'SVT_A'));
    }

    public function testARealVariableOfTheServerWinsOverTheFiles(): void
    {
        $this->files(['.env' => "SVT_B=from-file\n"]);
        $this->loadedByDotenv([]);
        $_SERVER['SVT_B'] = 'from-server';

        self::assertSame([['server', 'from-server', true], ['.env', 'from-file', false]], $this->layers($this->reader('dev'), 'SVT_B'));
    }

    public function testEmptyInTheEnvironmentTheVaultCounts(): void
    {
        $this->files(['.env' => "SVT_C=\n"]);
        $this->loadedByDotenv(['SVT_C' => '']);

        self::assertSame(
            [['.env', '', false], ['vault', 'from-vault', true]],
            $this->layers($this->reader('dev', self::vault(['SVT_C' => 'from-vault'])), 'SVT_C'),
        );
    }

    public function testTheEnvironmentWinsOverTheVault(): void
    {
        $this->files(['.env.dev.local' => "SVT_C=decrypted-to-local\n"]);
        $this->loadedByDotenv(['SVT_C' => 'decrypted-to-local']);

        self::assertSame(
            [['.env.dev.local', 'decrypted-to-local', true], ['vault', 'from-vault', false]],
            $this->layers($this->reader('dev', self::vault(['SVT_C' => 'from-vault'])), 'SVT_C'),
        );
    }

    public function testAVaultThatCannotBeDecrypted(): void
    {
        $this->files(['.env' => "SVT_C=\n"]);
        $this->loadedByDotenv(['SVT_C' => '']);

        self::assertSame(
            [['.env', '', true], ['vault', null, false]],
            $this->layers($this->reader('dev', self::vault(['SVT_C' => null])), 'SVT_C'),
        );
    }

    public function testASecretTheVaultDerives(): void
    {
        $this->loadedByDotenv([]);

        self::assertSame(
            [['vault', 'derived', true]],
            $this->layers($this->reader('dev', self::vault([], ['SVT_SECRET' => 'derived'])), 'SVT_SECRET'),
        );
    }

    public function testTheDefaultWhenMissingOrEmpty(): void
    {
        $this->files(['.env' => "SVT_E=\n"]);
        $this->loadedByDotenv(['SVT_E' => '']);
        $reader = $this->reader('dev', defaults: ['SVT_D' => 'info', 'SVT_E' => 'warning']);

        self::assertSame([['default', 'info', true]], $this->layers($reader, 'SVT_D'));
        self::assertSame([['.env', '', false], ['default', 'warning', true]], $this->layers($reader, 'SVT_E'));
    }

    public function testAVariableThatIsNowhere(): void
    {
        $this->loadedByDotenv([]);

        self::assertSame([], $this->reader('dev')->layers('SVT_NOWHERE'));
    }

    public function testTheCompiledFileReplacesTheOthers(): void
    {
        $this->files([
            '.env' => "SVT_F=base\n",
            '.env.local.php' => "<?php return ['SVT_F' => 'compiled', 'SVT_N' => 1];\n",
        ]);
        $this->loadedByDotenv(['SVT_F' => 'compiled']);

        self::assertSame([['.env.local.php', 'compiled', true]], $this->layers($this->reader('prod'), 'SVT_F'));
    }

    public function testACompiledFileOfAnotherEnvironmentIsIgnored(): void
    {
        $this->files([
            '.env' => "SVT_F=base\n",
            '.env.local.php' => "<?php return ['APP_ENV' => 'another-environment', 'SVT_F' => 'compiled'];\n",
        ]);
        $this->loadedByDotenv(['SVT_F' => 'base']);

        self::assertSame([['.env', 'base', true]], $this->layers($this->reader('dev'), 'SVT_F'));
    }

    public function testAValueDotenvLoadedFromAnUnknownFile(): void
    {
        $this->loadedByDotenv(['SVT_G' => 'somewhere']);

        self::assertSame([['dotenv', 'somewhere', true]], $this->layers($this->reader('dev'), 'SVT_G'));
    }

    /**
     * Os nomes de tudo o que os arquivos e o cofre definem, sem repetir; as
     * variáveis do servidor ficam de fora.
     */
    public function testTheNamesOfTheEnvironment(): void
    {
        $this->files(['.env' => "SVT_A=1\nSVT_B=2\n", '.env.dev' => "SVT_B=3\nSVT_C=4\n"]);
        $this->loadedByDotenv(['SVT_A' => '1', 'SVT_B' => '3', 'SVT_C' => '4']);
        $_SERVER['SVT_SERVER_ONLY'] = 'x';

        $names = $this->reader('dev', self::vault(['SVT_C' => 'v', 'SVT_VAULT' => 'w']))->names();
        sort($names);

        self::assertSame(['SVT_A', 'SVT_B', 'SVT_C', 'SVT_VAULT'], $names);
    }

    public function testResetReadsTheFilesAgain(): void
    {
        $this->files(['.env' => "SVT_A=first\n"]);
        $this->loadedByDotenv(['SVT_A' => 'first']);
        $reader = $this->reader('dev');
        $reader->layers('SVT_A');
        $this->files(['.env' => "SVT_A=second\n"]);

        self::assertSame([['.env', 'first', true]], $this->layers($reader, 'SVT_A'));

        $reader->reset();

        self::assertSame([['.env', 'second', true]], $this->layers($reader, 'SVT_A'));
    }

    /**
     * Um cofre em memória: nome => valor (null = não abre); $derived são os
     * que ele deriva sem estarem na lista (como o APP_SECRET do Symfony).
     *
     * @param array<string, string|null> $secrets
     * @param array<string, string>      $derived
     */
    private static function vault(array $secrets, array $derived = []): AbstractVault
    {
        return new class($secrets, $derived) extends AbstractVault implements EnvVarLoaderInterface {
            /**
             * @param array<string, string|null> $secrets
             * @param array<string, string>      $derived
             */
            public function __construct(private readonly array $secrets, private readonly array $derived)
            {
            }

            public function generateKeys(bool $override = false): bool
            {
                return false;
            }

            public function seal(string $name, string $value): void
            {
            }

            public function reveal(string $name): ?string
            {
                return $this->secrets[$name] ?? null;
            }

            public function remove(string $name): bool
            {
                return false;
            }

            public function list(bool $reveal = false): array
            {
                return array_map(static fn(): ?string => null, $this->secrets);
            }

            /**
             * @return array<string, string>
             */
            public function loadEnvVars(): array
            {
                return array_map(static fn(?string $value): string => (string) $value, $this->secrets) + $this->derived;
            }
        };
    }

    /**
     * @param array<string, string> $defaults
     */
    private function reader(string $environment, ?AbstractVault $vault = null, array $defaults = []): DotenvEnvironmentReader
    {
        return new DotenvEnvironmentReader($this->project, $environment, $vault, $defaults);
    }

    /**
     * @return list<array{string, string|null, bool}>
     */
    private function layers(DotenvEnvironmentReader $reader, string $name): array
    {
        return array_map(
            static fn(EnvironmentLayer $layer): array => [$layer->origin, $layer->value, $layer->active],
            $reader->layers($name),
        );
    }

    /**
     * @param array<string, string> $files
     */
    private function files(array $files): void
    {
        foreach ($files as $name => $content) {
            file_put_contents("{$this->project}/{$name}", $content);
        }
    }

    /**
     * O que o Dotenv deixaria no ambiente depois de ler os arquivos.
     *
     * @param array<string, string> $variables
     */
    private function loadedByDotenv(array $variables): void
    {
        foreach ($variables as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        $names = implode(',', array_keys($variables));
        $_ENV['SYMFONY_DOTENV_VARS'] = $names;
        $_SERVER['SYMFONY_DOTENV_VARS'] = $names;
    }
}

