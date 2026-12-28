<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Setting;

use App\Application\Setting\DTO\Reset\Request\ResetSettingRequest;
use App\Application\Setting\DTO\Update\Request\UpdateSettingRequest;
use App\Application\Setting\DTO\Update\Response\UpdateSettingResponse;
use App\Application\Setting\Port\EnvironmentReaderInterface;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Application\Setting\Port\SettingValueTesterInterface;
use App\Application\Setting\Shared\EnvironmentLayer;
use App\Application\Setting\Shared\SettingResolver;
use App\Application\Setting\UseCase\Front\GetFrontSettingsUseCase;
use App\Application\Setting\UseCase\Reset\ResetSettingUseCase;
use App\Application\Setting\UseCase\Update\UpdateSettingUseCase;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserValidationException;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingValueViolation;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Domain\User\ValueObject\Role;
use App\Infrastructure\Security\SecretMasker;
use App\Infrastructure\Setting\SodiumSettingCipher;
use App\Tests\Unit\Application\Admin\AdminTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Os UseCases das configurações do owner: gravar e remover um override
 * (com o log de auditoria na mesma transação e o cache limpo depois) e a
 * configuração do front.
 *
 * $this->events (AdminTestCase) recebe também "save-setting:<nome>",
 * "remove-setting:<nome>" e "clear" (o cache dos overrides).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingUseCasesTest extends AdminTestCase
{
    private SodiumSettingCipher $cipher;

    /**
     * @var array<string, SettingOverride>
     */
    private array $overrides = [];

    /**
     * @var array<string, string>
     */
    private array $cached = [];

    /**
     * O que o teste do valor responde (null = funciona).
     */
    private ?SettingValueViolation $refused = null;

    /**
     * As configurações que chegaram a ser testadas.
     *
     * @var list<string>
     */
    private array $tested = [];

    protected function setUp(): void
    {
        $this->cipher = new SodiumSettingCipher('an-app-secret-for-the-tests');
    }

    public function testTheOwnerOverridesASetting(): void
    {
        $response = $this->update('LOG_LEVEL', ' debug ');

        self::assertSame(['audit:setting_changed:no-flush', 'save-setting:LOG_LEVEL', 'clear'], $this->events);
        self::assertSame(['debug', false, 1, 'user1@example.com'], [
            $this->overrides['LOG_LEVEL']->value,
            $this->overrides['LOG_LEVEL']->encrypted,
            $this->overrides['LOG_LEVEL']->updatedById,
            $this->overrides['LOG_LEVEL']->updatedByEmail,
        ]);
        $entry = $this->onlyEntry();
        self::assertSame([1, null, null], [$entry->actorId, $entry->targetUserId, $entry->targetEmail]);
        self::assertSame(['setting' => 'LOG_LEVEL', 'value' => 'debug', 'previous_value' => 'info'], $entry->details);
        self::assertSame(['debug', true], [$response->setting->override?->value, $response->setting->override?->readable]);
        self::assertSame('Setting updated successfully', $response->message);
    }

    public function testChangingAnOverrideKeepsThePreviousValueInTheLog(): void
    {
        $this->store(new SettingOverride('LOG_LEVEL', 'debug', false, new DateTimeImmutable('2026-12-01'), 9, 'old@example.com'));

        $this->update('LOG_LEVEL', 'error');

        self::assertSame(['error', 1], [$this->overrides['LOG_LEVEL']->value, $this->overrides['LOG_LEVEL']->updatedById]);
        self::assertSame(['setting' => 'LOG_LEVEL', 'value' => 'error', 'previous_value' => 'debug'], $this->onlyEntry()->details);
    }

    public function testTheSameValueAgainIsAConflict(): void
    {
        $this->store(new SettingOverride('LOG_LEVEL', 'debug', false, new DateTimeImmutable('2026-12-01'), 1, 'user1@example.com'));

        $this->expectExceptionObject(BusinessLogicException::noChange('This setting already has this value'));

        try {
            $this->update('LOG_LEVEL', 'debug');
        } finally {
            self::assertSame([], $this->events);
        }
    }

    public function testASecretGoesEncryptedAndOutOfTheLog(): void
    {
        $response = $this->update('TMDB_TOKEN', 'a-token-of-the-owner');

        $stored = $this->overrides['TMDB_TOKEN'];
        self::assertTrue($stored->encrypted);
        self::assertFalse(str_contains($stored->value, 'a-token-of-the-owner'));
        self::assertSame('a-token-of-the-owner', $this->cipher->decrypt($stored->value));
        self::assertSame(['setting' => 'TMDB_TOKEN', 'secret' => true], $this->onlyEntry()->details);
        self::assertSame([null, $this->cipher->fingerprint('a-token-of-the-owner')], [
            $response->setting->override?->value,
            $response->setting->override?->fingerprint,
        ]);
    }

    /**
     * NOTA (dez/2026): o servidor de email e o TMDB dizem se o valor
     * funciona antes de ele valer para todo mundo.
     */
    public function testAValueThatDoesNotWorkIsNotSaved(): void
    {
        $this->refused = new SettingValueViolation('The email server did not accept this address: {reason}', ['{reason}' => 'wrong password']);

        try {
            $this->update('MAILER_DSN', 'smtp://a:b@c');
            self::fail('the value should be refused');
        } catch (UserValidationException $exception) {
            self::assertSame(['Value: The email server did not accept this address: wrong password'], $exception->getErrors());
        }

        self::assertSame([['MAILER_DSN'], []], [$this->tested, $this->events]);
    }

    public function testAnInvalidOrRepeatedValueIsNotEvenTested(): void
    {
        $this->store(new SettingOverride('LOG_LEVEL', 'debug', false, new DateTimeImmutable('2026-12-01'), 1, 'user1@example.com'));

        foreach (['verbose', 'debug'] as $value) {
            try {
                $this->update('LOG_LEVEL', $value);
                self::fail("{$value} should be refused");
            } catch (UserValidationException|BusinessLogicException) {
            }
        }

        self::assertSame([], $this->tested);
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function invalidValueProvider(): iterable
    {
        yield 'not a choice' => ['LOG_LEVEL', 'verbose', 'Value: Use one of: debug, info, notice, warning, error, critical, alert, emergency'];
        yield 'no value' => ['LOG_LEVEL', null, 'Value: Value is required (an empty text clears it, when the setting allows)'];
        yield 'empty where not allowed' => ['FRONTEND_UI_DOMAIN', '', 'Value: The value cannot be empty'];
        yield 'not a url' => ['FRONT_API_URL', 'api.example.com', 'Value: Use an address that starts with http:// or https://, without ? or #'];
    }

    #[DataProvider('invalidValueProvider')]
    public function testAnInvalidValueIsAValidationError(string $name, ?string $value, string $error): void
    {
        try {
            $this->update($name, $value);
            self::fail('the value should be refused');
        } catch (UserValidationException $exception) {
            self::assertSame([$error], $exception->getErrors());
        }

        self::assertSame([], $this->events);
    }

    /**
     * 404: não existe em lugar nenhum; 422: só leitura — do catálogo, ou uma
     * que só o ambiente conhece (KERNEL_CLASS).
     */
    public function testAnUnknownOrReadOnlySetting(): void
    {
        foreach (['NOT_IN_THE_CATALOG' => 404, 'APP_SECRET' => 422, 'SENTRY_DSN' => 422, 'KERNEL_CLASS' => 422] as $name => $status) {
            try {
                $this->update($name, 'x');
                self::fail("{$name} should be refused");
            } catch (BusinessLogicException $exception) {
                self::assertSame($status, $exception->getCode(), $name);
            }
        }

        self::assertSame([], $this->events);
    }

    /**
     * @return iterable<string, array{string, string, string|null, bool, bool}>
     */
    public static function lockoutProvider(): iterable
    {
        yield 'cors without the page' => ['CORS_ALLOW_ORIGIN', '^https://other\.example$', 'https://panel.example', false, false];
        yield 'cors with the page' => ['CORS_ALLOW_ORIGIN', '^https://panel\.example$', 'https://panel.example', false, true];
        yield 'cors for any origin' => ['CORS_ALLOW_ORIGIN', '*', 'https://panel.example', false, true];
        yield 'cors without an origin (same origin, console clients)' => ['CORS_ALLOW_ORIGIN', '^https://other\.example$', null, false, true];
        yield 'secure cookie over http' => ['JWT_REFRESH_COOKIE_SECURE', 'true', null, false, false];
        yield 'secure cookie over https' => ['JWT_REFRESH_COOKIE_SECURE', 'yes', null, true, true];
        yield 'no secure cookie over http' => ['JWT_REFRESH_COOKIE_SECURE', 'false', null, false, true];
    }

    /**
     * O owner não grava um valor que tranque o próprio painel.
     */
    #[DataProvider('lockoutProvider')]
    public function testAValueThatWouldLockThePanelOut(string $name, string $value, ?string $origin, bool $secure, bool $accepted): void
    {
        try {
            $this->update($name, $value, $origin, $secure);
            self::assertTrue($accepted, 'the value should be refused');
        } catch (UserValidationException $exception) {
            self::assertFalse($accepted, 'the value should be accepted: ' . implode('; ', $exception->getErrors()));
            self::assertStringStartsWith('Value: ', $exception->getErrors()[0]);
        }
    }

    public function testTheOwnerRemovesAnOverride(): void
    {
        $this->store(new SettingOverride('CORS_ALLOW_ORIGIN', '^https://old\.example$', false, new DateTimeImmutable('2026-12-01'), 1, 'user1@example.com'));

        $response = $this->resetUseCase()->execute(new ResetSettingRequest(name: 'CORS_ALLOW_ORIGIN', actorId: 1));

        self::assertSame(['audit:setting_reset:no-flush', 'remove-setting:CORS_ALLOW_ORIGIN', 'clear'], $this->events);
        self::assertArrayNotHasKey('CORS_ALLOW_ORIGIN', $this->overrides);
        self::assertSame(['setting' => 'CORS_ALLOW_ORIGIN', 'previous_value' => '^https://old\.example$'], $this->onlyEntry()->details);
        self::assertNull($response->setting->override);
        self::assertSame('Setting override removed successfully', $response->message);
    }

    public function testTheConsoleRemovesTheOverrideOfASecret(): void
    {
        $this->store(new SettingOverride('MAILER_DSN', $this->cipher->encrypt('smtp://a:b@c'), true, new DateTimeImmutable('2026-12-01'), 1, 'user1@example.com'));

        $this->resetUseCase()->execute(new ResetSettingRequest(name: 'MAILER_DSN', actorId: null));

        $entry = $this->onlyEntry();
        self::assertSame([null, null], [$entry->actorId, $entry->actorEmail]);
        self::assertSame(['setting' => 'MAILER_DSN', 'secret' => true], $entry->details);
    }

    public function testRemovingWhatIsNotThereIsAConflict(): void
    {
        $this->expectExceptionObject(BusinessLogicException::noChange('This setting has no override'));

        $this->resetUseCase()->execute(new ResetSettingRequest(name: 'LOG_LEVEL', actorId: 1));
    }

    public function testTheSettingsOfTheFront(): void
    {
        $this->cached = ['FRONT_CSP_IMG_SRC' => 'https://images.example', 'FRONT_ALLOWED_HOSTS' => '*'];

        $response = new GetFrontSettingsUseCase(new SettingCatalog(), $this->resolver(), $this->cache(), new IdentityTranslator())->execute();

        self::assertNull($response->apiUrl, 'an empty FRONT_API_URL is the address of the build');
        self::assertSame(['*'], $response->allowedHosts);
        self::assertSame([], $response->cspConnectSrc);
        self::assertSame(['https://images.example'], $response->cspImgSrc);
        self::assertSame(['https://www.youtube.com', 'https://www.youtube-nocookie.com'], $response->cspFrameSrc);
        self::assertNull($response->sentryDsn, 'an empty FRONT_SENTRY_DSN reports nothing');
    }

    private function update(string $name, ?string $value, ?string $origin = null, bool $secure = false): UpdateSettingResponse
    {
        $useCase = new UpdateSettingUseCase(
            $this->overrideRepository(),
            $this->owners(),
            $this->resolver(),
            $this->cipher,
            $this->cache(),
            $this->valueTester(),
            $this->auditTrail(),
            $this->validator(),
            new IdentityTranslator(),
        );

        return $useCase->execute(new UpdateSettingRequest(name: $name, actorId: 1, value: $value, origin: $origin, secure: $secure));
    }

    private function valueTester(): SettingValueTesterInterface
    {
        return new class($this->refused, $this->tested) implements SettingValueTesterInterface {
            /**
             * @param list<string> $tested
             */
            public function __construct(private ?SettingValueViolation $refused, private array &$tested)
            {
            }

            public function violation(SettingDefinition $definition, string $value): ?SettingValueViolation
            {
                $this->tested[] = $definition->name;

                return $this->refused;
            }
        };
    }

    private function resetUseCase(): ResetSettingUseCase
    {
        return new ResetSettingUseCase(
            $this->overrideRepository(),
            $this->owners(),
            $this->resolver(),
            $this->cache(),
            $this->auditTrail(),
            $this->validator(),
            new IdentityTranslator(),
        );
    }

    private function owners(): UserRepositoryInterface
    {
        return $this->users($this->user(1, Role::Owner));
    }

    private function store(SettingOverride $override): void
    {
        $this->overrides[$override->name] = $override;
    }

    private function resolver(): SettingResolver
    {
        $environment = new class implements EnvironmentReaderInterface {
            public function layers(string $name): array
            {
                return match ($name) {
                    'LOG_LEVEL' => [new EnvironmentLayer('default', 'info', true)],
                    'FRONT_API_URL', 'FRONT_CSP_CONNECT_SRC', 'FRONT_SENTRY_DSN' => [new EnvironmentLayer('.env', '', true)],
                    'FRONT_ALLOWED_HOSTS' => [new EnvironmentLayer('.env', 'ui.example', true)],
                    'FRONT_CSP_IMG_SRC' => [new EnvironmentLayer('.env', 'https://image.tmdb.org', true)],
                    'FRONT_CSP_FRAME_SRC' => [new EnvironmentLayer('.env', 'https://www.youtube.com,https://www.youtube-nocookie.com', true)],
                    'KERNEL_CLASS' => [new EnvironmentLayer('.env.test', 'App\\Kernel', true)],
                    default => [],
                };
            }

            public function names(): array
            {
                return ['FRONT_API_URL', 'FRONT_ALLOWED_HOSTS', 'FRONT_CSP_CONNECT_SRC', 'FRONT_CSP_IMG_SRC', 'FRONT_CSP_FRAME_SRC', 'FRONT_SENTRY_DSN', 'KERNEL_CLASS'];
            }
        };

        return new SettingResolver(new SettingCatalog(), $environment, $this->cipher, new SecretMasker([]));
    }

    private function overrideRepository(): SettingOverrideRepositoryInterface
    {
        return new class($this) implements SettingOverrideRepositoryInterface {
            public function __construct(private readonly SettingUseCasesTest $test)
            {
            }

            public function all(): array
            {
                return $this->test->storedOverrides();
            }

            public function findByName(string $name): ?SettingOverride
            {
                return $this->test->storedOverrides()[$name] ?? null;
            }

            public function save(SettingOverride $override, bool $flush = true): void
            {
                $this->test->saveOverride($override);
            }

            public function remove(SettingOverride $override, bool $flush = true): void
            {
                $this->test->removeOverride($override);
            }
        };
    }

    private function cache(): SettingOverrideCacheInterface
    {
        return new class($this) implements SettingOverrideCacheInterface {
            public function __construct(private readonly SettingUseCasesTest $test)
            {
            }

            public function value(string $name): ?string
            {
                return $this->test->cachedOverride($name);
            }

            public function clear(): void
            {
                $this->test->recordEvent('clear');
            }
        };
    }

    /**
     * @return array<string, SettingOverride>
     */
    public function storedOverrides(): array
    {
        return $this->overrides;
    }

    public function saveOverride(SettingOverride $override): void
    {
        $this->overrides[$override->name] = $override;
        $this->recordEvent('save-setting:' . $override->name);
    }

    public function removeOverride(SettingOverride $override): void
    {
        unset($this->overrides[$override->name]);
        $this->recordEvent('remove-setting:' . $override->name);
    }

    public function cachedOverride(string $name): ?string
    {
        return $this->cached[$name] ?? null;
    }
}
