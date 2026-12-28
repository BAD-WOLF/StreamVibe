<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Setting;

use App\Domain\Setting\Entity\SettingOverride;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * GET /{locale}/api/settings/front: a configuração do front, pública (ele a
 * busca antes do login) e sem cache — o que vale em cada FRONT_*, o
 * override do owner ou o ambiente.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class FrontSettingsApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private const string FRONT = '/en/api/settings/front';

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

    public function testItIsPublicAndNotCached(): void
    {
        foreach (['/pt_BR/api/settings/front', '/es/api/settings/front', '/en/api/settings/front'] as $uri) {
            $this->client->request('GET', $uri);

            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        }

        $body = $this->responseData($this->client);
        $this->assertTrue($body['success']);
        $this->assertSame('Front settings retrieved successfully', $body['message']);
        $this->assertSame(['api_url', 'allowed_hosts', 'csp_connect_src', 'csp_img_src', 'csp_frame_src', 'sentry_dsn'], array_keys($body['data']));
    }

    public function testTheEnvironment(): void
    {
        $data = $this->front();

        $apiUrl = $this->processValue('FRONT_API_URL');
        $this->assertSame($apiUrl === null || $apiUrl === '' ? null : $apiUrl, $data['api_url'], 'an empty FRONT_API_URL is the address of the build');
        $this->assertSame($this->fromEnvironment('FRONT_ALLOWED_HOSTS'), $data['allowed_hosts']);
        $this->assertSame($this->fromEnvironment('FRONT_CSP_CONNECT_SRC'), $data['csp_connect_src']);
        $this->assertSame($this->fromEnvironment('FRONT_CSP_IMG_SRC'), $data['csp_img_src']);
        $this->assertSame($this->fromEnvironment('FRONT_CSP_FRAME_SRC'), $data['csp_frame_src']);
    }

    public function testTheOverridesOfTheOwner(): void
    {
        $this->override('FRONT_API_URL', 'https://{hostname}:8443');
        $this->override('FRONT_ALLOWED_HOSTS', '*');
        $this->override('FRONT_CSP_IMG_SRC', '');
        $this->override('FRONT_CSP_CONNECT_SRC', 'https://live.example,https://cdn.example');
        $this->override('FRONT_SENTRY_DSN', 'https://abc123@o1.ingest.sentry.io/42');

        $data = $this->front();

        $this->assertSame('https://{hostname}:8443', $data['api_url']);
        $this->assertSame(['*'], $data['allowed_hosts']);
        $this->assertSame([], $data['csp_img_src'], 'an empty override clears the list');
        $this->assertSame('https://abc123@o1.ingest.sentry.io/42', $data['sentry_dsn']);
        $this->assertSame(['https://live.example', 'https://cdn.example'], $data['csp_connect_src']);
        $this->assertSame($this->fromEnvironment('FRONT_CSP_FRAME_SRC'), $data['csp_frame_src']);
    }

    /**
     * Sem JWT nenhum, de outra origem (o front): o front chama esta rota sem
     * o header Authorization.
     */
    public function testAnAnonymousCallerFromTheFrontIsEnough(): void
    {
        $this->client->request('GET', self::FRONT, server: ['HTTP_ORIGIN' => 'http://172.24.176.65:5173']);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Access-Control-Allow-Origin', 'http://172.24.176.65:5173');
    }

    /**
     * @return array<string, mixed>
     */
    private function front(): array
    {
        $this->client->request('GET', self::FRONT);
        $this->assertResponseIsSuccessful();

        return $this->responseData($this->client)['data'];
    }

    private function override(string $name, string $value): void
    {
        $this->entityManager->persist(new SettingOverride($name, $value, false, new DateTimeImmutable(), null, null));
        $this->entityManager->flush();
    }

    /**
     * O valor que o processo de teste tem (o mesmo Dotenv do kernel).
     */
    private function processValue(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) ? $value : null;
    }

    /**
     * Os itens do valor que o processo de teste tem.
     *
     * @return list<string>
     */
    private function fromEnvironment(string $name): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $this->processValue($name))),
            static fn(string $item): bool => $item !== '',
        ));
    }
}
