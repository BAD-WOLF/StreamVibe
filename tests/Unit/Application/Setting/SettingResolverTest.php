<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Setting;

use App\Application\Setting\DTO\Shared\Response\Model\SettingSource;
use App\Application\Setting\Port\EnvironmentReaderInterface;
use App\Application\Setting\Shared\EnvironmentLayer;
use App\Application\Setting\Shared\SettingResolver;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingGroup;
use App\Domain\Setting\ValueObject\SettingType;
use App\Infrastructure\Security\SecretMasker;
use App\Infrastructure\Setting\SodiumSettingCipher;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * SettingResolver: o override (quando existe e abre) vale por cima da fonte
 * ativa do ambiente, e os segredos saem sem o valor — só a impressão
 * digital, e o DSN com o usuário/senha trocados por ***. As configurações
 * do painel são as do catálogo e o resto do que o ambiente define.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingResolverTest extends TestCase
{
    private SodiumSettingCipher $cipher;

    /**
     * @var array<string, list<EnvironmentLayer>>
     */
    private array $layers = [];

    protected function setUp(): void
    {
        $this->cipher = new SodiumSettingCipher('an-app-secret-for-the-tests');
    }

    public function testAPlainSettingShowsItsValues(): void
    {
        $this->layers['LOG_LEVEL'] = [new EnvironmentLayer('.env.dev', 'debug', false), new EnvironmentLayer('default', 'info', true)];
        $definition = new SettingDefinition('LOG_LEVEL', SettingGroup::Logging, SettingType::Choice, overridable: true, choices: ['debug', 'info']);

        $summary = $this->resolver()->summary($definition, $this->override('LOG_LEVEL', 'warning', encrypted: false));

        self::assertSame(['LOG_LEVEL', 'logging', 'choice', false, true, false, ['debug', 'info']], [
            $summary->name, $summary->group, $summary->type, $summary->secret, $summary->overridable, $summary->allowsEmpty, $summary->choices,
        ]);
        self::assertSame(['warning', null, true, 'owner@example.com'], [
            $summary->override?->value, $summary->override?->fingerprint, $summary->override?->readable, $summary->override?->updatedBy,
        ]);
        self::assertSame([['.env.dev', 'debug', null, false], ['default', 'info', null, true]], self::sources($summary->sources));
    }

    public function testASecretShowsOnlyTheFingerprint(): void
    {
        $this->layers['TMDB_TOKEN'] = [new EnvironmentLayer('.env.test.local', 'token-from-the-environment', true), new EnvironmentLayer('vault', null, false)];
        $definition = new SettingDefinition('TMDB_TOKEN', SettingGroup::Integrations, SettingType::Text, secret: true, overridable: true);

        $summary = $this->resolver()->summary($definition, $this->override('TMDB_TOKEN', $this->cipher->encrypt('token-of-the-owner'), encrypted: true));

        self::assertSame([null, $this->cipher->fingerprint('token-of-the-owner'), true], [
            $summary->override?->value, $summary->override?->fingerprint, $summary->override?->readable,
        ]);
        self::assertSame([
            ['.env.test.local', null, $this->cipher->fingerprint('token-from-the-environment'), true],
            ['vault', null, null, false],
        ], self::sources($summary->sources));
    }

    public function testASecretDsnShowsTheAddressWithoutTheCredentials(): void
    {
        $this->layers['MAILER_DSN'] = [
            new EnvironmentLayer('server', 'smtp://mailer:a-password@smtp.example.com:587?verify_peer=0', true),
            new EnvironmentLayer('.env', 'https://a-sentry-key@o1.ingest.sentry.io/1', false),
            new EnvironmentLayer('.env.local', '', false),
        ];
        $definition = new SettingDefinition('MAILER_DSN', SettingGroup::Email, SettingType::Dsn, secret: true, overridable: true);

        $sources = self::sources($this->resolver()->summary($definition, null)->sources);

        self::assertSame(['smtp://mailer:***@smtp.example.com:587?verify_peer=0', 'https://***@o1.ingest.sentry.io/1', ''], array_column($sources, 1));
        self::assertSame([true, true, false], array_map(static fn(array $source): bool => $source[2] !== null, $sources), 'an empty value has no fingerprint');
    }

    public function testAnOverrideThatDoesNotOpenIsShownAndIgnored(): void
    {
        $this->layers['MAILER_DSN'] = [new EnvironmentLayer('.env', 'null://null', true)];
        $definition = new SettingDefinition('MAILER_DSN', SettingGroup::Email, SettingType::Dsn, secret: true, overridable: true);
        $override = $this->override('MAILER_DSN', new SodiumSettingCipher('another-app-secret')->encrypt('smtp://a:b@c'), encrypted: true);
        $resolver = $this->resolver();

        $summary = $resolver->summary($definition, $override);

        self::assertSame([null, null, false], [$summary->override?->value, $summary->override?->fingerprint, $summary->override?->readable]);
        self::assertNull($resolver->overrideValue($override));
        self::assertSame('null://null', $resolver->value($definition, $resolver->overrideValue($override)));
    }

    public function testTheValueThatCounts(): void
    {
        $this->layers['FRONT_API_URL'] = [new EnvironmentLayer('.env', '', true)];
        $this->layers['APP_ENV'] = [new EnvironmentLayer('server', 'test', true), new EnvironmentLayer('.env', 'dev', false)];
        $front = new SettingDefinition('FRONT_API_URL', SettingGroup::Front, SettingType::Url, overridable: true, allowsEmpty: true);
        $readOnly = new SettingDefinition('APP_ENV', SettingGroup::Application, SettingType::Choice, choices: ['dev', 'test']);
        $resolver = $this->resolver();

        self::assertSame('https://api.example.com', $resolver->value($front, 'https://api.example.com'));
        self::assertSame('', $resolver->value($front, null));
        self::assertSame('test', $resolver->value($readOnly, 'prod'), 'a read-only setting ignores an override');
        self::assertNull($resolver->value(new SettingDefinition('NOWHERE', SettingGroup::Application, SettingType::Text), null));
    }

    public function testThePanelHasTheCatalogAndTheRestOfTheEnvironment(): void
    {
        $this->layers = [
            'ZZ_LAST' => [new EnvironmentLayer('.env', 'z', true)],
            'KERNEL_CLASS' => [new EnvironmentLayer('.env.test', 'App\Kernel', true)],
            'LOG_LEVEL' => [new EnvironmentLayer('default', 'info', true)],
        ];
        $resolver = $this->resolver();
        $catalog = array_map(static fn(SettingDefinition $definition): string => $definition->name, new SettingCatalog()->all());

        $definitions = $resolver->definitions();
        $names = array_map(static fn(SettingDefinition $definition): string => $definition->name, $definitions);

        self::assertSame([...$catalog, 'KERNEL_CLASS', 'ZZ_LAST'], $names, 'the catalog in its order, then the others by name');
        $other = $definitions[count($catalog)];
        self::assertSame(['other', true, false], [$other->group->value, $other->secret, $other->overridable]);
        self::assertSame('KERNEL_CLASS', $resolver->definition('KERNEL_CLASS')?->name);
        self::assertSame('logging', $resolver->definition('LOG_LEVEL')?->group->value);
        self::assertNull($resolver->definition('NOWHERE'));
        self::assertSame([['.env.test', null, $this->cipher->fingerprint('App\Kernel'), true]], self::sources($resolver->summary($other, null)->sources), 'its value stays hidden');
    }

    public function testAReadOnlySettingHasNoOverride(): void
    {
        $this->layers['APP_ENV'] = [new EnvironmentLayer('server', 'test', true)];
        $definition = new SettingDefinition('APP_ENV', SettingGroup::Application, SettingType::Choice, choices: ['dev', 'test']);

        self::assertNull($this->resolver()->summary($definition, $this->override('APP_ENV', 'prod', encrypted: false))->override);
    }

    private function resolver(): SettingResolver
    {
        $reader = new class($this->layers) implements EnvironmentReaderInterface {
            /**
             * @param array<string, list<EnvironmentLayer>> $layers
             */
            public function __construct(private readonly array $layers)
            {
            }

            public function layers(string $name): array
            {
                return $this->layers[$name] ?? [];
            }

            public function names(): array
            {
                return array_keys($this->layers);
            }
        };

        return new SettingResolver(new SettingCatalog(), $reader, $this->cipher, new SecretMasker([]));
    }

    private function override(string $name, string $value, bool $encrypted): SettingOverride
    {
        return new SettingOverride($name, $value, $encrypted, new DateTimeImmutable('2026-12-24T12:00:00+00:00'), 1, 'owner@example.com');
    }

    /**
     * @param list<SettingSource> $sources
     *
     * @return list<array{string, string|null, string|null, bool}>
     */
    private static function sources(array $sources): array
    {
        return array_map(static fn(SettingSource $source): array => [$source->origin, $source->value, $source->fingerprint, $source->active], $sources);
    }
}
