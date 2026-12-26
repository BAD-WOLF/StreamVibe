<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Setting;

use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Infrastructure\Setting\SettingEnvVarProcessor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * SettingEnvVarProcessor: %env(setting:NOME)% vale o override do owner e,
 * sem ele (ou com o store quebrado), a variável de sempre.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingEnvVarProcessorTest extends TestCase
{
    public function testTheOverrideWins(): void
    {
        $processor = new SettingEnvVarProcessor(static fn(): SettingOverrideCacheInterface => self::overrides(['LOG_LEVEL' => 'debug']));

        self::assertSame('debug', $processor->getEnv('setting', 'LOG_LEVEL', static fn(): string => 'info'));
    }

    public function testAnEmptyOverrideIsAValue(): void
    {
        $processor = new SettingEnvVarProcessor(static fn(): SettingOverrideCacheInterface => self::overrides(['FRONT_CSP_IMG_SRC' => '']));

        self::assertSame('', $processor->getEnv('setting', 'FRONT_CSP_IMG_SRC', static fn(): string => 'https://image.tmdb.org'));
    }

    public function testWithoutOverrideTheEnvironmentCounts(): void
    {
        $asked = [];
        $processor = new SettingEnvVarProcessor(static fn(): SettingOverrideCacheInterface => self::overrides([]));

        $value = $processor->getEnv('setting', 'CORS_ALLOW_ORIGIN', static function (string $name) use (&$asked): string {
            $asked[] = $name;

            return '*';
        });

        self::assertSame(['*', ['CORS_ALLOW_ORIGIN']], [$value, $asked]);
    }

    public function testABrokenStoreMeansNoOverride(): void
    {
        $processor = new SettingEnvVarProcessor(static fn(): SettingOverrideCacheInterface => throw new RuntimeException('no database'));

        self::assertSame('*', $processor->getEnv('setting', 'CORS_ALLOW_ORIGIN', static fn(): string => '*'));
    }

    public function testThePrefix(): void
    {
        self::assertSame(['setting' => 'string'], SettingEnvVarProcessor::getProvidedTypes());
    }

    /**
     * @param array<string, string> $values
     */
    private static function overrides(array $values): SettingOverrideCacheInterface
    {
        return new class($values) implements SettingOverrideCacheInterface {
            /**
             * @param array<string, string> $values
             */
            public function __construct(private readonly array $values)
            {
            }

            public function value(string $name): ?string
            {
                return $this->values[$name] ?? null;
            }

            public function clear(): void
            {
            }
        };
    }
}
