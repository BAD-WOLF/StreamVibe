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
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * /{locale}/api/owner/vault-keys: o par de chaves do cofre, só do owner.
 *
 * O cofre é um só dos testes (app.vault.directory, when@test): o de
 * config/secrets/test não é tocado.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final class OwnerVaultKeyPairApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

    private const string KEYS = '/en/api/owner/vault-keys';

    private const string PASSWORD = 'SecurePassword123!';

    private KernelBrowser $client;

    private SodiumVault $vault;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();
        static::getContainer()->get('cache.login_throttling')->clear();

        $this->removeVault();
        $this->vault = $this->openVault();
        $this->vault->generateKeys();
        $this->vault->seal('TMDB_TOKEN', 'a very secret value');
    }

    protected function tearDown(): void
    {
        $this->removeVault();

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

    public function testTheStateNeverShowsTheKeysNorTheSecrets(): void
    {
        $this->owner();
        $this->client->request('GET', self::KEYS);
        $this->assertResponseIsSuccessful();
        $keyPair = $this->responseData($this->client)['data']['key_pair'];

        $this->assertSame(['environment', 'fingerprint', 'secrets', 'updated_at', 'problem', 'writable'], array_keys($keyPair));
        $this->assertSame(['test', 1, null, true], [$keyPair['environment'], $keyPair['secrets'], $keyPair['problem'], $keyPair['writable']]);
        $this->assertStringNotContainsString('a very secret value', (string) $this->client->getResponse()->getContent());
    }

    public function testGeneratingAPairKeepsTheSecrets(): void
    {
        $this->owner();
        $before = $this->fingerprint();

        $this->postJson($this->client, self::KEYS . '/generate', ['password' => self::PASSWORD]);
        $this->assertResponseIsSuccessful();
        $after = $this->responseData($this->client)['data']['key_pair'];
        $this->assertNotSame($before, $after['fingerprint']);
        $this->assertNull($after['problem']);
        $this->assertSame('a very secret value', $this->openVault()->reveal('TMDB_TOKEN'));

        $entry = $this->onlyEntry();
        $this->assertSame(['vault_keys_generated', 'owner@example.com'], [$entry->action->value, $entry->actorEmail]);
        $this->assertEqualsCanonicalizing(['environment' => 'test', 'fingerprint' => $after['fingerprint'], 'previous_fingerprint' => $before], $entry->details);
    }

    public function testUploadingAPair(): void
    {
        $this->owner();
        $pair = sodium_crypto_box_keypair();
        $body = [
            'password' => self::PASSWORD,
            'private_key' => base64_encode($pair),
            'public_key' => base64_encode(sodium_crypto_box_publickey($pair)),
        ];

        $this->postJson($this->client, self::KEYS . '/upload', ['private_key' => '<?php return "nope";'] + $body);
        $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');

        $this->postJson($this->client, self::KEYS . '/upload', $body);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData($this->client)['data']['key_pair']['problem']);
        $this->assertSame('a very secret value', $this->openVault()->reveal('TMDB_TOKEN'));
        $this->assertSame('vault_keys_uploaded', $this->onlyEntry()->action->value);

        $this->postJson($this->client, self::KEYS . '/upload', $body);
        $this->assertApiError($this->client, Response::HTTP_CONFLICT, 'business_logic_error');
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

    private function openVault(): SodiumVault
    {
        return new SodiumVault(static::getContainer()->getParameter('app.vault.directory'));
    }

    private function removeVault(): void
    {
        new Filesystem()->remove(dirname(static::getContainer()->getParameter('app.vault.directory')));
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
