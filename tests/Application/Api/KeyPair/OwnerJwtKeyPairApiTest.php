<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\KeyPair;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\User\Entity\User;
use App\Domain\User\ValueObject\Role;
use App\Tests\Helper\ApiAuthenticationTrait;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * /{locale}/api/owner/jwt-keys: o par de chaves do JWT, só do owner.
 *
 * Os arquivos são os de var/jwt-test (phpunit.dist.xml); cada teste os
 * devolve como estavam.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final class OwnerJwtKeyPairApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

    private const string KEYS = '/en/api/owner/jwt-keys';

    private const string PASSWORD = 'SecurePassword123!';

    private KernelBrowser $client;

    /**
     * @var array<string, string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();
        static::getContainer()->get('cache.login_throttling')->clear();

        foreach (['private.pem', 'public.pem'] as $name) {
            $path = static::getContainer()->getParameter('kernel.project_dir') . '/var/jwt-test/' . $name;
            $this->files[$path] = (string) file_get_contents($path);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $path => $content) {
            file_put_contents($path, $content);
        }

        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testOnlyTheOwnerGetsIn(): void
    {
        $this->authenticateClient($this->client, $this->makeUser('admin@example.com', Role::Admin));

        foreach ([['GET', self::KEYS], ['POST', self::KEYS . '/generate'], ['POST', self::KEYS . '/upload']] as [$method, $uri]) {
            $this->client->request($method, $uri);
            $this->assertApiError($this->client, Response::HTTP_FORBIDDEN, 'http_error');
        }
    }

    public function testTheStateNeverShowsTheKeys(): void
    {
        $this->owner();
        $this->client->request('GET', self::KEYS);
        $this->assertResponseIsSuccessful();
        $keyPair = $this->responseData($this->client)['data']['key_pair'];

        $this->assertSame(['environment', 'fingerprint', 'bits', 'updated_at', 'problem', 'writable'], array_keys($keyPair));
        $this->assertSame(['test', null, true], [$keyPair['environment'], $keyPair['problem'], $keyPair['writable']]);
        $this->assertStringNotContainsString('BEGIN', (string) $this->client->getResponse()->getContent());
    }

    public function testGeneratingAPairEndsTheTokensAlreadyIssued(): void
    {
        $owner = $this->owner();
        $before = $this->fingerprint();

        $this->postJson($this->client, self::KEYS . '/generate', ['password' => self::PASSWORD]);
        $this->assertResponseIsSuccessful();
        $after = $this->responseData($this->client)['data']['key_pair'];
        $this->assertNotSame($before, $after['fingerprint']);
        $this->assertSame([null, 4096], [$after['problem'], $after['bits']]);

        $this->client->request('GET', self::KEYS);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->authenticateClient($this->client, $owner);
        $this->assertSame($after['fingerprint'], $this->fingerprint(), 'a new token works with the new pair');

        $entry = $this->onlyEntry();
        $this->assertSame(['jwt_keys_generated', 'owner@example.com'], [$entry->action->value, $entry->actorEmail]);
        $this->assertEqualsCanonicalizing(['environment' => 'test', 'fingerprint' => $after['fingerprint'], 'previous_fingerprint' => $before], $entry->details);
    }

    public function testUploadingAPair(): void
    {
        $this->owner();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $private, 'my own passphrase');
        $details = openssl_pkey_get_details($key);
        $this->assertNotFalse($details);
        $body = [
            'password' => self::PASSWORD,
            'private_key' => $private,
            'public_key' => $details['key'],
            'passphrase' => 'my own passphrase',
        ];

        $this->postJson($this->client, self::KEYS . '/upload', ['passphrase' => 'wrong'] + $body);
        $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');

        $this->postJson($this->client, self::KEYS . '/upload', $body);
        $this->assertResponseIsSuccessful();
        $keyPair = $this->responseData($this->client)['data']['key_pair'];
        $this->assertSame([null, 2048], [$keyPair['problem'], $keyPair['bits']]);
        $this->assertSame('jwt_keys_uploaded', $this->onlyEntry()->action->value);
    }

    public function testTheWrongPasswordChangesNothingAndIsLimited(): void
    {
        $this->owner();
        $before = $this->fingerprint();

        foreach (range(1, 5) as $ignored) {
            $this->postJson($this->client, self::KEYS . '/generate', ['password' => 'not the password']);
            $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        }

        $this->postJson($this->client, self::KEYS . '/generate', ['password' => self::PASSWORD]);
        $this->assertApiError($this->client, Response::HTTP_TOO_MANY_REQUESTS, 'business_logic_error');
        $this->assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));

        $this->assertSame($before, $this->fingerprint());
        $this->assertCount(0, static::getContainer()->get('doctrine')->getRepository(AuditLogEntry::class)->findAll());
    }

    private function fingerprint(): string
    {
        $this->client->request('GET', self::KEYS);
        $this->assertResponseIsSuccessful();

        return $this->responseData($this->client)['data']['key_pair']['fingerprint'];
    }

    private function onlyEntry(): AuditLogEntry
    {
        $entries = static::getContainer()->get('doctrine')->getRepository(AuditLogEntry::class)->findAll();
        $this->assertCount(1, $entries);

        return $entries[0];
    }

    private function owner(): User
    {
        $owner = $this->makeUser('owner@example.com', Role::Owner);
        $this->authenticateClient($this->client, $owner);

        return $owner;
    }

    private function makeUser(string $email, Role $role): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = UserTestBuilder::create()->withEmail($email)->withPassword('hashed_password_123')->verified(true)->build();
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $user->assignRole($role);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
