<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Setting;

use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingGroup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * SettingCatalog: as variáveis do painel do owner, e o que fica de fora
 * dos overrides — o que o banco precisa para abrir, a chave que cifra os
 * overrides, as chaves do JWT e o que nasce antes do banco (Sentry).
 *
 * Os segredos do catálogo são os mesmos que o SecretMasker esconde
 * (config/services.yaml): uma lista não pode andar sem a outra.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingCatalogTest extends TestCase
{
    private SettingCatalog $catalog;

    protected function setUp(): void
    {
        $this->catalog = new SettingCatalog();
    }

    public function testNamesAreUniqueAndInTheFormatOfTheRoute(): void
    {
        $names = $this->names($this->catalog->all());

        self::assertSame(array_values(array_unique($names)), $names);

        foreach ($names as $name) {
            self::assertMatchesRegularExpression('/^[A-Z][A-Z0-9_]{0,63}$/', $name);
        }
    }

    public function testWhatTheOwnerCanOverride(): void
    {
        $overridable = array_filter($this->catalog->all(), static fn(SettingDefinition $definition): bool => $definition->overridable);

        self::assertSame([
            'FRONTEND_UI_DOMAIN',
            'CORS_ALLOW_ORIGIN',
            'JWT_REFRESH_COOKIE_SECURE',
            'MAILER_DSN',
            'TMDB_TOKEN',
            'MOVIE_CACHE_SECONDS',
            'LOG_LEVEL',
            'FRONT_API_URL',
            'FRONT_ALLOWED_HOSTS',
            'FRONT_CSP_CONNECT_SRC',
            'FRONT_CSP_IMG_SRC',
            'FRONT_CSP_FRAME_SRC',
            'FRONT_SENTRY_DSN',
        ], $this->names($overridable));
    }

    public function testTheReadOnlyOnes(): void
    {
        foreach (['APP_ENV', 'APP_SECRET', 'DATABASE_URL', 'JWT_SECRET_KEY', 'JWT_PUBLIC_KEY', 'JWT_PASSPHRASE', 'REDIS_URL', 'SENTRY_DSN'] as $name) {
            self::assertFalse($this->catalog->find($name)->overridable ?? true, $name);
        }
    }

    public function testTheSecretsAreTheOnesTheSecretMaskerHides(): void
    {
        $services = Yaml::parseFile(dirname(__DIR__, 4).'/config/services.yaml', Yaml::PARSE_CUSTOM_TAGS);
        $masked = array_keys($services['services']['App\Infrastructure\Security\SecretMasker']['arguments']['$secrets']);
        $plain = array_values(array_filter($masked, static fn(int|string $name): bool => !str_contains((string) $name, ' ')));
        $secrets = $this->names(array_filter($this->catalog->all(), static fn(SettingDefinition $definition): bool => $definition->secret));
        sort($plain);
        sort($secrets);

        self::assertSame($secrets, $plain);

        // os secretos sobrescrevíveis entram também com o valor que vale (setting:)
        foreach ($this->catalog->all() as $definition) {
            if ($definition->secret && $definition->overridable) {
                self::assertContains("{$definition->name} (override)", $masked);
            }
        }
    }

    public function testTheFrontGroupIsWhatTheFrontReads(): void
    {
        self::assertSame(
            ['FRONT_API_URL', 'FRONT_ALLOWED_HOSTS', 'FRONT_CSP_CONNECT_SRC', 'FRONT_CSP_IMG_SRC', 'FRONT_CSP_FRAME_SRC', 'FRONT_SENTRY_DSN'],
            $this->names($this->catalog->inGroup(SettingGroup::Front)),
        );

        foreach ($this->catalog->inGroup(SettingGroup::Front) as $definition) {
            self::assertFalse($definition->secret, "{$definition->name} is public (GET /settings/front)");
        }
    }

    /**
     * Uma variável que o catálogo não conhece: só leitura e escondida (pode
     * ser um segredo).
     */
    public function testAnUnknownVariable(): void
    {
        $unknown = $this->catalog->unknown('KERNEL_CLASS');

        self::assertSame(['KERNEL_CLASS', SettingGroup::Other, true, false, false], [
            $unknown->name, $unknown->group, $unknown->secret, $unknown->overridable, $unknown->allowsEmpty,
        ]);
        self::assertSame([], $this->catalog->inGroup(SettingGroup::Other), 'the catalog itself has none');
    }

    public function testEveryChoiceSettingHasChoices(): void
    {
        foreach ($this->catalog->all() as $definition) {
            self::assertSame($definition->type->value === 'choice', $definition->choices !== [], $definition->name);
        }

        self::assertNull($this->catalog->find('NOT_IN_THE_CATALOG'));
    }

    /**
     * @param array<int, SettingDefinition> $definitions
     *
     * @return list<string>
     */
    private function names(array $definitions): array
    {
        return array_values(array_map(static fn(SettingDefinition $definition): string => $definition->name, $definitions));
    }
}
