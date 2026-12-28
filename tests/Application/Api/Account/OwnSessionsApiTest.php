<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Account;

use App\Domain\User\Entity\User;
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
 * As sessões da própria pessoa:
 *
 * - GET /{locale}/api/me/sessions
 * - DELETE /{locale}/api/me/sessions/{sessionId}
 * - DELETE /{locale}/api/me/sessions (as outras)
 *
 * Cada sessão é um login de verdade, com um navegador diferente.
 *
 * NOTA (dez/2026): criado com as rotas.
 */
final class OwnSessionsApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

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

    public function testListsWhereTheAccountIsOpenAndWhichOneIsAsking(): void
    {
        $this->makeUser('ana@example.com');
        $this->makeUser('bia@example.com');
        $this->login('bia@example.com', 'Edge');
        $laptop = $this->login('ana@example.com', 'Firefox');
        $this->login('ana@example.com', 'Chrome');

        $data = $this->sessions($laptop);

        $this->assertSame(['current', 'sessions'], array_keys($data));
        $this->assertCount(2, $data['sessions'], 'only the ones of the account');
        $this->assertSame(['id', 'created_at', 'last_used_at', 'expires_at', 'ip', 'user_agent'], array_keys($data['sessions'][0]));
        $browsers = array_column($data['sessions'], 'user_agent', 'id');
        $this->assertSame('Firefox', $browsers[$data['current']]);
        sort($browsers);
        $this->assertSame(['Chrome', 'Firefox'], $browsers);
    }

    public function testEndingASessionLogsThatBrowserOutAtOnce(): void
    {
        $this->makeUser('ana@example.com');
        $laptop = $this->login('ana@example.com', 'Firefox');
        $phone = $this->login('ana@example.com', 'Chrome');
        $phoneSession = $this->sessions($phone)['current'];

        $this->requestAs($laptop, 'DELETE', '/en/api/me/sessions/'.$phoneSession);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['session_id' => $phoneSession], $this->responseData($this->client)['data']);
        $this->requestAs($phone, 'GET', '/en/api/me');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->requestAs($laptop, 'GET', '/en/api/me');
        $this->assertResponseIsSuccessful();

        $this->requestAs($laptop, 'DELETE', '/en/api/me/sessions/'.$phoneSession);
        $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
    }

    public function testEndingTheOthersKeepsTheOneThatAsks(): void
    {
        $this->makeUser('ana@example.com');
        $this->makeUser('bia@example.com');
        $other = $this->login('bia@example.com', 'Edge');
        $this->login('ana@example.com', 'Firefox');
        $this->login('ana@example.com', 'Safari');
        $phone = $this->login('ana@example.com', 'Chrome');

        $this->requestAs($phone, 'DELETE', '/en/api/me/sessions');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['revoked_sessions' => 2], $this->responseData($this->client)['data']);
        $this->assertSame(['Chrome'], array_column($this->sessions($phone)['sessions'], 'user_agent'));
        $this->assertCount(1, $this->sessions($other)['sessions'], 'another account keeps its own');
    }

    /**
     * O número de uma sessão de outra pessoa não encerra nada, e a resposta é a mesma
     * de uma que não existe.
     */
    public function testTheSessionOfAnotherAccountIsNotFound(): void
    {
        $this->makeUser('ana@example.com');
        $this->makeUser('bia@example.com');
        $ana = $this->login('ana@example.com', 'Firefox');
        $bia = $this->login('bia@example.com', 'Edge');

        $this->requestAs($ana, 'DELETE', '/en/api/me/sessions/'.$this->sessions($bia)['current']);

        $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
        $this->requestAs($bia, 'GET', '/en/api/me');
        $this->assertResponseIsSuccessful();
    }

    /**
     * Um access token que não veio de um login (os do console) não tem sessão.
     */
    public function testAnAccessTokenWithoutASessionHasNoCurrentOne(): void
    {
        $user = $this->makeUser('ana@example.com');
        $this->login('ana@example.com', 'Firefox');
        $this->client->setServerParameters([]);
        $this->authenticateClient($this->client, $user);

        $this->client->request('GET', '/en/api/me/sessions');

        $data = $this->responseData($this->client)['data'];
        $this->assertNull($data['current']);
        $this->assertCount(1, $data['sessions']);
    }

    /**
     * Entra na conta com um navegador e devolve o access token.
     */
    private function login(string $email, string $browser): string
    {
        $this->client->getCookieJar()->clear();
        $this->client->setServerParameters(['HTTP_USER_AGENT' => $browser]);
        $this->postJson($this->client, '/api/login_check', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertResponseIsSuccessful();
        $token = $this->responseData($this->client)['token'];
        $this->assertIsString($token);

        return $token;
    }

    private function requestAs(string $token, string $method, string $uri): void
    {
        $this->client->request($method, $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sessions(string $token): array
    {
        $this->requestAs($token, 'GET', '/en/api/me/sessions');
        $this->assertResponseIsSuccessful();

        return $this->responseData($this->client)['data'];
    }

    private function makeUser(string $email): User
    {
        $user = UserTestBuilder::create()
            ->withEmail($email)
            ->withPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(new User(), self::PASSWORD))
            ->verified()
            ->build();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }
}
