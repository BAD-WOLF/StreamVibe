<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Character;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\User\Entity\User;
use App\Domain\User\ValueObject\Role;
use App\Tests\Helper\ApiAuthenticationTrait;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\CharacterZipTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * /{locale}/api/characters (pública) e /{locale}/api/owner/characters (só do owner).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class OwnerCharactersApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;
    use CharacterZipTrait;

    private const string CHARACTERS = '/en/api/characters';

    private const string OWNER = '/en/api/owner/characters';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();
        $this->removeImages();
    }

    protected function tearDown(): void
    {
        $this->removeImages();
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testOnlyTheOwnerUploadsAndClears(): void
    {
        foreach (['POST', 'DELETE'] as $method) {
            $this->client->request($method, self::OWNER);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        }

        $this->authenticateClient($this->client, $this->makeUser('admin@example.com', Role::Admin));

        foreach (['POST', 'DELETE'] as $method) {
            $this->client->request($method, self::OWNER);
            $this->assertApiError($this->client, Response::HTTP_FORBIDDEN, 'http_error');
        }
    }

    public function testAZipOfAnyNameGoesToTheScreens(): void
    {
        $this->owner();
        $this->upload($this->makeZip([
            'one.png' => $this->makePng(500, 500, 10),
            'folder/two.png' => $this->makePng(40, 40, 200),
            'notes.txt' => 'hi',
        ]), 'qualquer coisa (1).zip');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['added' => 2, 'repeated' => 0, 'damaged' => 0, 'ignored' => 1, 'total' => 2], $this->responseData($this->client)['data']);

        $entry = $this->lastEntry();
        $this->assertSame(['characters_uploaded', 'owner@example.com'], [$entry->action->value, $entry->actorEmail]);
        $this->assertEqualsCanonicalizing(['added' => 2, 'repeated' => 0, 'damaged' => 0, 'ignored' => 1, 'total' => 2], $entry->details);

        // Quem ainda não entrou também as vê.
        $this->client->setServerParameter('HTTP_AUTHORIZATION', '');
        $names = $this->names();
        $this->assertCount(2, $names);

        $this->client->request('GET', self::CHARACTERS . '/' . $names[0]);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/webp');
        $this->assertInstanceOf(BinaryFileResponse::class, $this->client->getResponse());
        $this->assertStringContainsString('immutable', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->request('GET', self::CHARACTERS . '/nope.webp');
        $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
    }

    /**
     * NOTA (dez/2026): saía com 200, sem nenhum byte, e o navegador a guardava
     * por um ano: a imagem ficava quebrada até depois de enviada de novo.
     */
    public function testAnEmptyImageIsNeitherListedNorSent(): void
    {
        $this->owner();
        $this->upload($this->makeZip(['one.png' => $this->makePng(40, 40)]), 'one.zip');
        [$name] = $this->names();
        file_put_contents(static::getContainer()->getParameter('app.characters.directory') . '/' . $name, '');

        $this->assertSame([], $this->names());

        $this->client->request('GET', self::CHARACTERS . '/' . $name);
        $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
        $this->assertStringNotContainsString('immutable', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    /**
     * NOTA (dez/2026): em dev o Symfony transforma os avisos do PHP em erro, e
     * uma imagem estragada dentro do zip derrubava o envio inteiro com um 500.
     */
    public function testADamagedImageDoesNotStopTheOthers(): void
    {
        $this->owner();
        $this->upload($this->makeDamagedZip(), 'damaged.zip');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['added' => 1, 'repeated' => 0, 'damaged' => 1, 'ignored' => 0, 'total' => 1], $this->responseData($this->client)['data']);
    }

    public function testAWrongFileIsRefused(): void
    {
        $this->owner();

        $this->client->request('POST', self::OWNER, server: ['CONTENT_TYPE' => 'multipart/form-data; boundary=x']);
        $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');

        $path = (string) tempnam(sys_get_temp_dir(), 'characters');
        file_put_contents($path, 'not a zip');
        $this->upload($path, 'fake.zip');
        $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');

        $this->assertSame([], $this->names());
    }

    public function testClearing(): void
    {
        $this->owner();
        $this->upload($this->makeZip(['one.png' => $this->makePng(40, 40)]), 'one.zip');
        $this->assertResponseIsSuccessful();

        $this->client->request('DELETE', self::OWNER);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['removed' => 1], $this->responseData($this->client)['data']);
        $this->assertSame('characters_cleared', $this->lastEntry()->action->value);
        $this->assertSame([], $this->names());
    }

    private function upload(string $path, string $name): void
    {
        $this->client->request(
            'POST',
            self::OWNER,
            files: ['file' => new UploadedFile($path, $name, 'application/zip', test: true)],
            server: ['CONTENT_TYPE' => 'multipart/form-data; boundary=x'],
        );
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        $this->client->request('GET', self::CHARACTERS);
        $this->assertResponseIsSuccessful();

        return $this->responseData($this->client)['data']['characters'];
    }

    private function lastEntry(): AuditLogEntry
    {
        $entries = static::getContainer()->get('doctrine')->getRepository(AuditLogEntry::class)->findBy([], ['id' => 'DESC'], 1);
        $this->assertCount(1, $entries);

        return $entries[0];
    }

    private function removeImages(): void
    {
        new Filesystem()->remove(static::getContainer()->getParameter('app.characters.directory'));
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
        $user->assignRole($role);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
