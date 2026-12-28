<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\EnvironmentReaderInterface;
use App\Application\Setting\Shared\EnvironmentLayer;
use Symfony\Bundle\FrameworkBundle\Secrets\AbstractVault;
use Symfony\Component\DependencyInjection\EnvVarLoaderInterface;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Implementação da EnvironmentReaderInterface: de onde vem cada variável,
 * do jeito que o Symfony resolve %env(NOME)% (EnvVarProcessor e
 * Dotenv::bootEnv()).
 *
 * 1. "server": a variável está no ambiente ($_ENV, $_SERVER ou getenv())
 *    e não foi o Dotenv que a pôs lá (não está em SYMFONY_DOTENV_VARS) —
 *    veio do servidor, do contêiner, do phpunit.dist.xml. Ela ganha de
 *    todos os arquivos: o Dotenv não sobrescreve uma variável de verdade.
 * 2. Os arquivos, do que vale mais para o que vale menos:
 *    .env.<ambiente>.local, .env.<ambiente>, .env.local (fora dos
 *    ambientes de teste) e .env — ou só o .env.local.php, quando o
 *    composer dump-env o gerou para este ambiente (aí os outros nem são
 *    lidos). Cada arquivo é lido de novo com Dotenv::parse(), sem mexer no
 *    ambiente do processo.
 * 3. "vault": o cofre do ambiente (config/secrets/<ambiente>). Só vale com
 *    a variável ausente ou vazia nas fontes acima. Sem a chave de
 *    decifrar, o valor vem null. O APP_SECRET que não está no cofre é
 *    derivado da chave dele.
 * 4. "default": o padrão da configuração para quando a variável não existe
 *    ou está vazia (%env(default:parametro:NOME)%; $defaults em
 *    config/services.yaml).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class DotenvEnvironmentReader implements EnvironmentReaderInterface, ResetInterface
{
    /**
     * Os arquivos que o Dotenv leu, do que vale mais para o que vale menos
     * (nome do arquivo => variáveis).
     *
     * @var array<string, array<string, string>>|null
     */
    private ?array $files = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $vaultList = null;

    /**
     * @var array<string|\Stringable>|null
     */
    private ?array $vaultVars = null;

    /**
     * @param string                                                  $projectDir       %kernel.project_dir%
     * @param string                                                  $environment      %kernel.environment%
     * @param \Symfony\Bundle\FrameworkBundle\Secrets\AbstractVault|null $vault         secrets.vault (null = cofre desligado)
     * @param array<string, string>                                   $defaults         nome => o padrão da configuração
     * @param list<string>                                            $testEnvironments os ambientes sem .env.local (os test_envs do runtime)
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly string $environment,
        private readonly ?AbstractVault $vault = null,
        private readonly array $defaults = [],
        private readonly array $testEnvironments = ['test'],
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function layers(string $name): array
    {
        $current = self::current($name);
        $fromServer = $current !== null && !in_array($name, self::dotenvNames(), true);
        $found = [];

        if ($fromServer) {
            $found[] = ['server', $current];
        }

        $dotenvIndex = null;

        foreach ($this->files() as $origin => $variables) {
            if (array_key_exists($name, $variables)) {
                $dotenvIndex ??= count($found);
                $found[] = [$origin, $variables[$name]];
            }
        }

        if (!$fromServer && $current !== null && $dotenvIndex === null) {
            // o Dotenv a carregou de um arquivo que este leitor não conhece
            $dotenvIndex = count($found);
            $found[] = ['dotenv', $current];
        }

        $vault = $this->vaultValue($name);
        $vaultIndex = null;

        if ($vault !== false) {
            $vaultIndex = count($found);
            $found[] = ['vault', $vault];
        }

        $defaultIndex = null;

        if (array_key_exists($name, $this->defaults)) {
            $defaultIndex = count($found);
            $found[] = ['default', $this->defaults[$name]];
        }

        $environmentIndex = $fromServer ? 0 : $dotenvIndex;
        $active = match (true) {
            $current !== null && $current !== '' => $environmentIndex,
            is_string($vault) && $vault !== '' => $vaultIndex,
            $defaultIndex !== null => $defaultIndex,
            $current !== null => $environmentIndex,
            default => null,
        };

        $layers = [];

        foreach ($found as $index => [$origin, $value]) {
            $layers[] = new EnvironmentLayer(origin: $origin, value: $value, active: $index === $active);
        }

        return $layers;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function names(): array
    {
        $names = [];

        foreach ($this->files() as $variables) {
            $names += array_fill_keys(array_keys($variables), true);
        }

        try {
            $this->vaultList ??= $this->vault?->list() ?? [];
        } catch (Throwable) {
            $this->vaultList = [];
        }

        $names += array_fill_keys(array_keys($this->vaultList), true);

        return array_map('strval', array_keys($names));
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function reset(): void
    {
        $this->files = null;
        $this->vaultList = null;
        $this->vaultVars = null;
    }

    /**
     * O valor que o processo vê agora, na ordem do EnvVarProcessor.
     *
     * @param string $name
     *
     * @return string|null null = não está no ambiente
     */
    private static function current(string $name): ?string
    {
        $value = $_ENV[$name] ?? (str_starts_with($name, 'HTTP_') ? null : ($_SERVER[$name] ?? null));

        if ($value === null) {
            $value = getenv($name);
            $value = $value === false ? null : $value;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * As variáveis que o Dotenv pôs no ambiente.
     *
     * @return list<string>
     */
    private static function dotenvNames(): array
    {
        $names = self::current('SYMFONY_DOTENV_VARS');

        return $names === null || $names === '' ? [] : explode(',', $names);
    }

    /**
     * @return array<string, array<string, string>>
     *
     * @psalm-suppress UnresolvableInclude o .env.local.php do "composer dump-env"
     */
    private function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        $base = rtrim($this->projectDir, '/').'/.env';
        $compiled = is_file($base.'.local.php') ? include $base.'.local.php' : null;

        if (
            is_array($compiled)
            && (!isset($compiled['APP_ENV']) || (self::current('APP_ENV') ?? $compiled['APP_ENV']) === $compiled['APP_ENV'])
        ) {
            return $this->files = ['.env.local.php' => self::strings($compiled)];
        }

        $names = [".env.{$this->environment}.local", ".env.{$this->environment}"];

        if (!in_array($this->environment, $this->testEnvironments, true)) {
            $names[] = '.env.local';
        }

        $names[] = is_file($base) || !is_file($base.'.dist') ? '.env' : '.env.dist';
        $files = [];

        foreach ($names as $file) {
            $path = dirname($base).'/'.$file;

            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            try {
                $files[$file] = self::strings((new Dotenv())->parse((string) file_get_contents($path), $path));
            } catch (Throwable) {
                // um arquivo que o Dotenv não consegue ler também não entrou no ambiente
            }
        }

        return $this->files = $files;
    }

    /**
     * O valor no cofre: false = o cofre não tem a variável; null = tem, mas
     * não abre.
     *
     * @param string $name
     *
     * @return string|false|null
     */
    private function vaultValue(string $name): string|false|null
    {
        if ($this->vault === null) {
            return false;
        }

        try {
            $this->vaultList ??= $this->vault->list();

            if (array_key_exists($name, $this->vaultList)) {
                return $this->vault->reveal($name);
            }

            $this->vaultVars ??= $this->vault instanceof EnvVarLoaderInterface ? $this->vault->loadEnvVars() : [];

            if (!array_key_exists($name, $this->vaultVars)) {
                return false;
            }

            $value = (string) $this->vaultVars[$name];

            return $value === '' ? null : $value;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<mixed> $variables
     *
     * @return array<string, string>
     */
    private static function strings(array $variables): array
    {
        $strings = [];

        foreach ($variables as $name => $value) {
            if (is_string($name) && is_scalar($value)) {
                $strings[$name] = (string) $value;
            }
        }

        return $strings;
    }
}
