<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Setting;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\User\Entity\User;
use App\Domain\User\ValueObject\Role;
use App\Tests\Helper\ApiAuthenticationTrait;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * /{locale}/api/owner/settings: as configurações da aplicação, só do owner.
 *
 * - a lista mostra cada variável do catálogo com as fontes do ambiente — e
 *   depois o resto do que os arquivos .env e o cofre definem, escondido —, e
 *   nenhum segredo sai com o valor;
 * - um override vale na requisição seguinte — o CORS do nelmio, o cookie
 *   da sessão (gesdinet) e o nível do arquivo de log;
 * - o painel não aceita um valor que o tranque (o CORS sem a origem da
 *   página, o cookie Secure sem HTTPS);
 * - gravar e remover entram no log de auditoria, sem o valor dos segredos.
 *
 * Os valores de verdade dos segredos são procurados na resposta sem
 * aparecer na mensagem de uma falha.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class OwnerSettingsApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

    private const string SETTINGS = '/en/api/owner/settings';

    private const string PANEL_ORIGIN = 'https://panel.example';

    private const string PASSWORD = 'SecurePassword123!';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testOnlyTheOwnerGetsIn(): void
    {
        $this->client->request('GET', self::SETTINGS);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->authenticateClient($this->client, $this->makeUser('admin@example.com', Role::Admin));

        foreach ([['GET', self::SETTINGS], ['POST', self::SETTINGS . '/LOG_LEVEL'], ['DELETE', self::SETTINGS . '/LOG_LEVEL']] as [$method, $uri]) {
            $this->client->request($method, $uri);
            $error = $this->assertApiError($this->client, Response::HTTP_FORBIDDEN, 'http_error');
            $this->assertSame("Access Denied. The user doesn't have ROLE_OWNER.", $error['message'], "{$method} {$uri}");
        }
    }

    public function testTheListHasEverySettingOfTheEnvironment(): void
    {
        $data = $this->asOwner('GET', self::SETTINGS);
        $catalog = array_map(static fn(SettingDefinition $definition): string => $definition->name, new SettingCatalog()->all());
        $names = array_column($data['settings'], 'name');

        $this->assertSame($catalog, array_slice($names, 0, count($catalog)), 'the catalog first, in its order');

        // o resto do que os arquivos e o cofre definem (KERNEL_CLASS está no .env.test): só leitura e escondido
        $others = array_slice($data['settings'], count($catalog));
        $otherNames = array_column($others, 'name');
        $sorted = $otherNames;
        sort($sorted);
        $this->assertSame($sorted, $otherNames, 'the others by name');
        $this->assertContains('KERNEL_CLASS', $otherNames);

        foreach ($others as $other) {
            $this->assertSame(['other', true, false], [$other['group'], $other['secret'], $other['overridable']], $other['name']);
        }

        foreach ($data['settings'] as $setting) {
            $this->assertSame(['name', 'group', 'type', 'secret', 'overridable', 'allows_empty', 'choices', 'override', 'sources'], array_keys($setting));
            $this->assertNull($setting['override']);
            $this->assertLessThanOrEqual(1, count(array_filter(array_column($setting['sources'], 'active'), static fn(bool $active): bool => $active)), "{$setting['name']}: one active source at most");

            foreach ($setting['sources'] as $source) {
                $this->assertSame(['origin', 'value', 'fingerprint', 'active'], array_keys($source));

                if ($setting['secret'] === false) {
                    $this->assertNull($source['fingerprint'], $setting['name']);
                } elseif ($setting['type'] !== 'dsn') {
                    $this->assertContains($source['value'], [null, ''], "{$setting['name']} must not show its value");
                }
            }
        }

        $settings = array_column($data['settings'], null, 'name');
        $this->assertSame(
            ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'],
            $settings['LOG_LEVEL']['choices'],
        );
        $this->assertContains(['origin' => 'default', 'value' => 'info', 'fingerprint' => null, 'active' => $this->processValue('LOG_LEVEL') === null], $settings['LOG_LEVEL']['sources']);
        $this->assertSame($this->processValue('CORS_ALLOW_ORIGIN'), $this->activeValue($settings['CORS_ALLOW_ORIGIN']));
        $this->assertSame($this->processValue('FRONT_ALLOWED_HOSTS'), $this->activeValue($settings['FRONT_ALLOWED_HOSTS']));
    }

    public function testNoSecretLeavesTheApi(): void
    {
        $content = $this->listContent();

        foreach (['APP_SECRET', 'TMDB_TOKEN'] as $name) {
            $value = $this->processValue($name);

            if ($value !== null && strlen($value) >= 12) {
                $this->assertFalse(str_contains($content, $value), "{$name} leaked into the list");
            }
        }

        $password = parse_url((string) $this->processValue('DATABASE_URL'), PHP_URL_PASS);

        if (is_string($password) && strlen($password) >= 8) {
            $this->assertFalse(str_contains($content, $password), 'the password of the database leaked into the list');
        }

        $settings = array_column($this->responseData($this->client)['data']['settings'], null, 'name');

        foreach ($settings['DATABASE_URL']['sources'] as $source) {
            if ($source['value'] !== null && str_contains($source['value'], '@')) {
                $this->assertMatchesRegularExpression('#^[a-z0-9+.-]+://[^:@/]*(:\*\*\*)?@#i', $source['value']);
            }
        }
    }

    public function testTheOwnerOverridesASetting(): void
    {
        $owner = $this->owner();

        $setting = $this->update('LOG_LEVEL', 'debug');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Setting updated successfully', $this->responseData($this->client)['message']);
        $this->assertSame(['debug', null, true, 'owner@example.com'], [
            $setting['override']['value'],
            $setting['override']['fingerprint'],
            $setting['override']['readable'],
            $setting['override']['updated_by'],
        ]);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $setting['override']['updated_at']));

        $this->update('LOG_LEVEL', 'debug');
        $error = $this->assertApiError($this->client, Response::HTTP_CONFLICT, 'business_logic_error');
        $this->assertSame('This setting already has this value', $error['message']);

        $entry = $this->onlyAuditEntry();
        $this->assertSame(['setting_changed', (int) $owner->getId(), null], [$entry->action->value, $entry->actorId, $entry->targetUserId]);
        $this->assertSame(['setting' => 'LOG_LEVEL', 'value' => 'debug', 'previous_value' => $this->processValue('LOG_LEVEL') ?: 'info'], $entry->details);

        $listed = array_column($this->asOwner('GET', self::SETTINGS)['settings'], null, 'name');
        $this->assertSame('debug', $listed['LOG_LEVEL']['override']['value']);
    }

    public function testASecretIsSavedEncryptedAndNeverComesBack(): void
    {
        $this->owner();

        $setting = $this->update('TMDB_TOKEN', 'a-token-the-owner-typed-in-the-panel');
        $this->assertResponseIsSuccessful();
        $this->assertFalse(str_contains((string) $this->client->getResponse()->getContent(), 'a-token-the-owner-typed-in-the-panel'));
        $this->assertNull($setting['override']['value']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', (string) $setting['override']['fingerprint']);

        $stored = $this->entityManager->getRepository(SettingOverride::class)->find('TMDB_TOKEN');
        $this->assertInstanceOf(SettingOverride::class, $stored);
        $this->assertTrue($stored->encrypted);
        $this->assertFalse(str_contains($stored->value, 'a-token-the-owner-typed-in-the-panel'));

        $this->assertSame(['setting' => 'TMDB_TOKEN', 'secret' => true], $this->onlyAuditEntry()->details);
        $this->assertFalse(str_contains($this->listContent(), 'a-token-the-owner-typed-in-the-panel'));

        // um DSN aparece com a senha escondida; o transporte null continua sem enviar nada
        $mailer = $this->update('MAILER_DSN', 'null://mailer:the-password-of-the-mailer@null');
        $this->assertResponseIsSuccessful();
        $this->assertSame('null://mailer:***@null', $mailer['override']['value']);
    }

    public function testInvalidRequests(): void
    {
        $this->owner();

        $this->update('LOG_LEVEL', 'verbose');
        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertSame(['Value: Use one of: debug, info, notice, warning, error, critical, alert, emergency'], $error['errors']);

        $this->postJson($this->client, self::SETTINGS . '/LOG_LEVEL', []);
        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertSame(['Value: Value is required (an empty text clears it, when the setting allows)'], $error['errors']);

        $this->postJson($this->client, self::SETTINGS . '/LOG_LEVEL', ['value' => ['debug']]);
        $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');

        $this->update('NOT_IN_THE_CATALOG', 'x');
        $error = $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
        $this->assertSame('Setting with identifier "NOT_IN_THE_CATALOG" not found', $error['message']);

        $this->update('APP_SECRET', 'x');
        $error = $this->assertApiError($this->client, Response::HTTP_UNPROCESSABLE_ENTITY, 'business_logic_error');
        $this->assertSame('Invalid operation: APP_SECRET (This setting can only be changed on the server)', $error['message']);

        // uma variável que só o ambiente conhece também é só leitura
        $this->update('KERNEL_CLASS', 'x');
        $this->assertApiError($this->client, Response::HTTP_UNPROCESSABLE_ENTITY, 'business_logic_error');

        $this->client->request('POST', self::SETTINGS . '/log_level');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->assertSame(0, $this->countEntities(AuditLogEntry::class));
        $this->assertSame(0, $this->countEntities(SettingOverride::class));
    }

    /**
     * Um CORS_ALLOW_ORIGIN do painel vale na requisição seguinte — e o
     * painel não grava um que bloqueie a própria página.
     */
    public function testTheCorsOfTheOwner(): void
    {
        $this->owner();

        $this->update('CORS_ALLOW_ORIGIN', '^https://other\.example$', ['HTTP_ORIGIN' => self::PANEL_ORIGIN]);
        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertSame(['Value: This value does not allow the origin of this page (https://panel.example): the panel would lose access to the API'], $error['errors']);

        $this->update('CORS_ALLOW_ORIGIN', '^https://panel\.example$', ['HTTP_ORIGIN' => self::PANEL_ORIGIN]);
        $this->assertResponseIsSuccessful();

        $this->preflight(self::PANEL_ORIGIN);
        $this->assertResponseHeaderSame('Access-Control-Allow-Origin', self::PANEL_ORIGIN);

        $this->preflight('http://172.24.176.65:5173');
        $this->assertResponseNotHasHeader('Access-Control-Allow-Origin');

        $this->client->request('DELETE', self::SETTINGS . '/CORS_ALLOW_ORIGIN');
        $this->assertResponseIsSuccessful();

        $this->preflight('http://172.24.176.65:5173');
        $this->assertResponseHeaderSame('Access-Control-Allow-Origin', 'http://172.24.176.65:5173');
    }

    /**
     * JWT_REFRESH_COOKIE_SECURE (bool:setting:) chega ao cookie da sessão; e
     * ligar sem HTTPS é recusado (ninguém continuaria logado).
     */
    public function testTheSessionCookieOfTheOwner(): void
    {
        $this->owner();
        $this->makeUserWithPassword('session@example.com');

        $this->update('JWT_REFRESH_COOKIE_SECURE', 'false');
        $this->assertResponseIsSuccessful();
        $this->assertFalse($this->loginCookie('session@example.com')->isSecure());

        $this->update('JWT_REFRESH_COOKIE_SECURE', 'true');
        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertStringStartsWith('Value: The API is not on HTTPS', $error['errors'][0]);

        $this->update('JWT_REFRESH_COOKIE_SECURE', 'true', ['HTTPS' => 'on']);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->loginCookie('session@example.com')->isSecure());
    }

    /**
     * O LOG_LEVEL do painel vale para o arquivo de log desde o começo da
     * requisição seguinte: com "error", o aviso da validação recusada não
     * entra; sem o override (o "info" do ambiente de teste), entra.
     */
    public function testTheLogLevelOfTheOwner(): void
    {
        $this->owner();
        $this->update('LOG_LEVEL', 'error');
        $this->assertResponseIsSuccessful();

        $written = $this->logWrittenBy(fn() => $this->postJson($this->client, self::SETTINGS . '/FRONT_API_URL', []));
        $this->assertFalse(str_contains($written, 'owner_update_setting_request'), 'a warning was written with LOG_LEVEL=error');

        $this->client->request('DELETE', self::SETTINGS . '/LOG_LEVEL');
        $this->assertResponseIsSuccessful();

        $written = $this->logWrittenBy(fn() => $this->postJson($this->client, self::SETTINGS . '/FRONT_API_URL', []));
        $this->assertStringContainsString('owner_update_setting_request', $written);
    }

    public function testTheOwnerRemovesAnOverride(): void
    {
        $owner = $this->owner();
        $this->update('FRONT_API_URL', 'https://api.example.com/');
        $this->assertResponseIsSuccessful();

        $this->client->request('DELETE', self::SETTINGS . '/FRONT_API_URL');
        $this->assertResponseIsSuccessful();
        $body = $this->responseData($this->client);
        $this->assertSame('Setting override removed successfully', $body['message']);
        $this->assertSame(['FRONT_API_URL', null], [$body['data']['setting']['name'], $body['data']['setting']['override']]);

        $this->client->request('DELETE', self::SETTINGS . '/FRONT_API_URL');
        $error = $this->assertApiError($this->client, Response::HTTP_CONFLICT, 'business_logic_error');
        $this->assertSame('This setting has no override', $error['message']);

        $this->client->request('DELETE', self::SETTINGS . '/APP_ENV');
        $this->assertApiError($this->client, Response::HTTP_UNPROCESSABLE_ENTITY, 'business_logic_error');

        $entries = $this->entityManager->getRepository(AuditLogEntry::class)->findBy([], ['id' => 'ASC']);
        $this->assertSame(['setting_changed', 'setting_reset'], array_map(static fn(AuditLogEntry $entry): string => $entry->action->value, $entries));
        $this->assertSame(['setting' => 'FRONT_API_URL', 'previous_value' => 'https://api.example.com'], $entries[1]->details);
        $this->assertSame((int) $owner->getId(), $entries[1]->actorId);
    }

    /**
     * @return array<string, mixed> o `data` da resposta
     */
    private function asOwner(string $method, string $uri): array
    {
        $this->owner();
        $this->client->request($method, $uri);
        $this->assertResponseIsSuccessful();
        $body = $this->responseData($this->client);
        $this->assertTrue($body['success']);

        return $body['data'];
    }

    private function owner(): User
    {
        $owner = $this->makeUser('owner@example.com', Role::Owner);
        $this->authenticateClient($this->client, $owner);

        return $owner;
    }

    /**
     * POST /owner/settings/{name}; devolve o `setting` da resposta (vazio num erro).
     *
     * @param array<string, string> $server
     *
     * @return array<string, mixed>
     */
    private function update(string $name, string $value, array $server = []): array
    {
        $this->client->request(
            'POST',
            self::SETTINGS . '/' . $name,
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'] + $server,
            json_encode(['value' => $value], JSON_THROW_ON_ERROR),
        );

        return $this->responseData($this->client)['data']['setting'] ?? [];
    }

    private function listContent(): string
    {
        $this->asOwner('GET', self::SETTINGS);

        return (string) $this->client->getResponse()->getContent();
    }

    private function preflight(string $origin): void
    {
        $this->client->request('OPTIONS', '/en/api/token/refresh', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
    }

    private function loginCookie(string $email): Cookie
    {
        $authorization = $this->client->getServerParameter('HTTP_AUTHORIZATION');
        $this->unauthenticateClient($this->client);
        $this->postJson($this->client, '/api/login_check', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertResponseIsSuccessful();
        $this->client->setServerParameter('HTTP_AUTHORIZATION', (string) $authorization);

        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'refresh_token') {
                return $cookie;
            }
        }

        $this->fail('The login did not set the refresh token cookie');
    }

    /**
     * O que a requisição acrescentou ao test.log.
     */
    private function logWrittenBy(callable $request): string
    {
        $path = static::getContainer()->getParameter('kernel.logs_dir') . '/test.log';
        clearstatcache();
        $before = is_file($path) ? (int) filesize($path) : 0;

        $request();

        clearstatcache();
        $after = is_file($path) ? (int) filesize($path) : 0;

        // passou de 10 MiB no meio: o arquivo novo começou do zero
        return $after === 0 ? '' : (string) file_get_contents($path, offset: $after < $before ? 0 : $before);
    }

    private function onlyAuditEntry(): AuditLogEntry
    {
        $entries = $this->entityManager->getRepository(AuditLogEntry::class)->findAll();
        $this->assertCount(1, $entries);

        return $entries[0];
    }

    /**
     * O valor que o processo de teste tem (o Dotenv do PHPUnit é o mesmo do kernel).
     */
    private function processValue(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $setting
     */
    private function activeValue(array $setting): ?string
    {
        foreach ($setting['sources'] as $source) {
            if ($source['active'] === true) {
                return $source['value'];
            }
        }

        return null;
    }

    private function makeUser(string $email, Role $role): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $existing = $em->getRepository(User::class)->findOneBy(['email' => $email]);

        if ($existing instanceof User) {
            return $existing;
        }

        $user = UserTestBuilder::create()
            ->withEmail($email)
            ->withPassword('hashed_password_123')
            ->verified(true)
            ->build();
        $user->assignRole($role);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function makeUserWithPassword(string $email): void
    {
        $user = $this->makeUser($email, Role::User);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        static::getContainer()->get(EntityManagerInterface::class)->flush();
    }
}
