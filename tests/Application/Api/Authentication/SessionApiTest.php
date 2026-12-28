<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Authentication;

use App\Domain\Authentication\Entity\RefreshToken;
use App\Domain\User\Entity\User;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * A sessão: login, renovação e logout com o refresh token no cookie
 * (config/packages/gesdinet_jwt_refresh_token.yaml).
 *
 * - POST /api/login_check: devolve só o access token no corpo e o refresh
 *   token num cookie HttpOnly, Secure, SameSite=Strict;
 * - POST /{locale}/api/token/refresh: lê o cookie, devolve outro access
 *   token e troca o refresh token (o usado ainda vale por 60 s, para as
 *   outras abas; o resto da troca está no RotatingRefreshTokenManagerTest);
 * - POST /{locale}/api/logout: apaga o refresh token do banco e manda o
 *   navegador apagar o cookie.
 *
 * As requisições vão por HTTPS (setUp): o cookie é Secure, e o BrowserKit,
 * como o navegador, só o devolve por HTTPS.
 *
 * NOTA (nov/2026): criado quando o refresh token saiu do corpo das
 * respostas (e do localStorage do front) para o cookie.
 * NOTA (dez/2026): o banco guarda a sessão, e não mais o token.
 */
final class SessionApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private const string PASSWORD = 'SecurePassword123!';

    private const string COOKIE = 'refresh_token';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->setServerParameter('HTTPS', 'on');

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // POST /api/login_check
    // ------------------------------------------------------------------

    public function testLoginReturnsOnlyTheAccessTokenAndSetsTheRefreshCookie(): void
    {
        $this->makeUser('session@example.com');

        $this->login('session@example.com');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['token'], array_keys($this->responseData($this->client)));

        $cookie = $this->responseCookie();
        $this->assertNotNull($cookie, 'The login did not set the refresh token cookie');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        $this->assertSame('/', $cookie->getPath());
        $this->assertNull($cookie->getDomain(), 'The cookie must stay on the API host (host-only)');
        $this->assertGreaterThan(time() + 2592000 - 60, $cookie->getExpiresTime());

        $this->assertSame([$this->sessionCodeOf($cookie)], $this->sessionCodesFor('session@example.com'));
    }

    /**
     * Sem o Content-Type o firewall não reconhece o login: a resposta diz o que
     * falta, em vez de um 404.
     */
    public function testLoginWithoutTheJsonContentTypeSaysWhatIsMissing(): void
    {
        $this->client->request('POST', '/api/login_check', content: '{"email":"ana@example.com","password":"x"}');

        $error = $this->assertApiError($this->client, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'http_error');
        $this->assertStringContainsString('Content-Type: application/json', $error['message']);
    }

    /**
     * O email com qualquer maiúscula: a conta (e o JWT dela) é uma só.
     */
    public function testLoginIgnoresTheCaseOfTheEmail(): void
    {
        $this->makeUser('ana@example.com');

        $this->login('Ana@Example.com');

        $this->assertResponseIsSuccessful();
        $token = (string) $this->responseData($this->client)['token'];
        $this->assertSame('ana@example.com', $this->jwtUsername($token));

        $this->client->request('GET', '/en/api/me', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}"]);
        $this->assertResponseIsSuccessful();
    }

    /**
     * Outra conta no mesmo navegador: o login apaga o refresh token que
     * chegou no cookie (o da sessão anterior) e cria um novo, da conta que
     * entrou. Sem single_use, o login devolvia o token da conta anterior.
     */
    public function testLoginWithAnotherAccountReplacesThePreviousSession(): void
    {
        $this->makeUser('first@example.com');
        $this->makeUser('second@example.com');

        $this->login('first@example.com');
        $firstCookie = $this->responseCookie();
        $this->assertNotNull($firstCookie);

        $this->login('second@example.com');
        $this->assertResponseIsSuccessful();
        $secondCookie = $this->responseCookie();
        $this->assertNotNull($secondCookie);

        $this->assertNotSame($this->sessionCodeOf($firstCookie), $this->sessionCodeOf($secondCookie));
        $this->assertSame([], $this->sessionCodesFor('first@example.com'));
        $this->assertSame([$this->sessionCodeOf($secondCookie)], $this->sessionCodesFor('second@example.com'));

        $this->client->request('POST', '/en/api/token/refresh');
        $this->assertResponseIsSuccessful();
        $this->assertSame('second@example.com', $this->jwtUsername((string) $this->responseData($this->client)['token']));
    }

    // ------------------------------------------------------------------
    // POST /{locale}/api/token/refresh
    // ------------------------------------------------------------------

    public function testRefreshReadsTheCookieAndRotatesTheRefreshToken(): void
    {
        $this->makeUser('rotate@example.com');
        $this->login('rotate@example.com');
        $loginCookie = $this->responseCookie();
        $this->assertNotNull($loginCookie);

        $this->client->request('POST', '/en/api/token/refresh');

        $this->assertResponseIsSuccessful();
        $data = $this->responseData($this->client);
        $this->assertSame(['token'], array_keys($data));
        $this->assertSame('rotate@example.com', $this->jwtUsername((string) $data['token']));

        $rotatedCookie = $this->responseCookie();
        $this->assertNotNull($rotatedCookie, 'The refresh did not send the new refresh token');
        $this->assertNotSame($loginCookie->getValue(), $rotatedCookie->getValue());
        $this->assertTrue($rotatedCookie->isHttpOnly());
        $this->assertTrue($rotatedCookie->isSecure());
        $this->assertSame($this->sessionCodeOf($loginCookie), $this->sessionCodeOf($rotatedCookie), 'The session must stay the same');
        $this->assertSame([$this->sessionCodeOf($rotatedCookie)], $this->sessionCodesFor('rotate@example.com'));
    }

    /**
     * Duas abas renovam com o mesmo cookie (ou um F5 antes de a resposta
     * chegar): as duas continuam na sessão, com o mesmo cookie novo.
     */
    public function testTwoTabsRenewingWithTheSameCookieStayInTheSession(): void
    {
        $this->makeUser('tabs@example.com');
        $this->login('tabs@example.com');
        $loginCookie = $this->responseCookie();
        $this->assertNotNull($loginCookie);

        $this->client->request('POST', '/en/api/token/refresh');
        $firstTab = $this->responseCookie();
        $this->useRefreshCookie((string) $loginCookie->getValue());
        $this->client->request('POST', '/en/api/token/refresh');

        $this->assertResponseIsSuccessful();
        $this->assertNotNull($firstTab);
        $this->assertSame($firstTab->getValue(), $this->responseCookie()?->getValue());
        $this->assertCount(1, $this->sessionCodesFor('tabs@example.com'));
    }

    /**
     * Passado o prazo, o refresh token usado não vale mais, e usá-lo de novo
     * encerra a sessão: quem copiou o cookie cai junto.
     */
    public function testARotatedRefreshTokenEndsTheSession(): void
    {
        $this->makeUser('reuse@example.com');
        $this->login('reuse@example.com');
        $loginCookie = $this->responseCookie();
        $this->assertNotNull($loginCookie);

        $this->client->request('POST', '/en/api/token/refresh');
        $this->assertResponseIsSuccessful();
        $rotatedCookie = $this->responseCookie();
        $this->assertNotNull($rotatedCookie);

        static::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE refresh_tokens SET rotated_at = :before',
            ['before' => new DateTimeImmutable('-'.(RefreshToken::GRACE_SECONDS + 5).' seconds')->format('Y-m-d H:i:s')],
        );

        foreach ([$loginCookie, $rotatedCookie] as $cookie) {
            $this->useRefreshCookie((string) $cookie->getValue());
            $this->client->request('POST', '/en/api/token/refresh');
            $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        }

        $this->assertSame([], $this->sessionCodesFor('reuse@example.com'));
    }

    /**
     * O refresh token só vem do cookie: no corpo, não renova nada.
     */
    public function testTheRefreshTokenIsOnlyReadFromTheCookie(): void
    {
        $this->makeUser('body@example.com');
        $this->login('body@example.com');
        $cookie = $this->responseCookie();
        $this->assertNotNull($cookie);
        $this->client->getCookieJar()->clear();

        $this->postJson($this->client, '/en/api/token/refresh', ['refresh_token' => $cookie->getValue()]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertNull($this->responseCookie());
    }

    /**
     * O access token leva o número da sessão: encerrada ela, ele para de
     * valer na hora, e não em até 15 minutos.
     */
    public function testTheAccessTokenEndsWithItsSession(): void
    {
        $this->makeUser('ana@example.com');
        $this->login('ana@example.com');
        $atLogin = (string) $this->responseData($this->client)['token'];
        $this->client->request('POST', '/en/api/token/refresh');
        $renewed = (string) $this->responseData($this->client)['token'];

        foreach ([$atLogin, $renewed] as $token) {
            $this->client->request('GET', '/en/api/me', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}"]);
            $this->assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/en/api/logout');
        $this->assertResponseIsSuccessful();

        foreach ([$atLogin, $renewed] as $token) {
            $this->client->request('GET', '/en/api/me', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}"]);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        }
    }

    /**
     * A sessão guarda o email da conta. Uma conta apagada direto no banco deixa
     * as sessões dela lá, e uma conta nova com o mesmo email não as herda.
     */
    public function testANewAccountStartsWithoutTheSessionsOfAnOldOne(): void
    {
        $this->makeUser('again@example.com');
        $this->login('again@example.com');
        $old = (string) $this->responseData($this->client)['token'];
        static::getContainer()->get(Connection::class)->executeStatement('DELETE FROM "user"');

        $this->postJson($this->client, '/en/api/register', [
            'email' => 'again@example.com',
            'password' => 'AnotherSecurePassword1!',
            'agreeTerms' => true,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        $this->client->request('GET', '/en/api/me', server: ['HTTP_AUTHORIZATION' => "Bearer {$old}"]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->client->request('POST', '/en/api/token/refresh');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertSame([], $this->sessionCodesFor('again@example.com'));
    }

    public function testTheLoginRecordsWhereItCameFrom(): void
    {
        $this->makeUser('ana@example.com');
        $this->client->setServerParameter('HTTP_USER_AGENT', "Fire\xfffox\x00 140");

        $this->login('ana@example.com');

        $this->assertResponseIsSuccessful();
        $session = $this->entityManager
            ->createQuery('SELECT session FROM '.RefreshToken::class.' session WHERE session.username = :email')
            ->setParameter('email', 'ana@example.com')
            ->getOneOrNullResult();
        $this->assertInstanceOf(RefreshToken::class, $session);
        $this->assertSame(['127.0.0.1', 'Fire?fox 140'], [$session->ip, $session->userAgent]);
    }

    public function testRefreshOnlyAcceptsPost(): void
    {
        $this->client->request('GET', '/en/api/token/refresh');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testRefreshWithoutTheCookieIsUnauthorized(): void
    {
        $this->client->request('POST', '/en/api/token/refresh');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    // ------------------------------------------------------------------
    // POST /{locale}/api/logout
    // ------------------------------------------------------------------

    public function testLogoutRevokesTheRefreshTokenAndClearsTheCookie(): void
    {
        $this->makeUser('logout@example.com');
        $this->login('logout@example.com');
        $loginCookie = $this->responseCookie();
        $this->assertNotNull($loginCookie);

        $this->client->request('POST', '/en/api/logout');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['code' => 200, 'message' => 'The supplied refresh_token has been invalidated.'],
            $this->responseData($this->client),
        );

        $cleared = $this->responseCookie();
        $this->assertNotNull($cleared, 'The logout did not clear the cookie');
        $this->assertTrue($cleared->isCleared());
        $this->assertSame([], $this->sessionCodesFor('logout@example.com'));

        $this->useRefreshCookie((string) $loginCookie->getValue());
        $this->client->request('POST', '/en/api/token/refresh');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * O logout vale em qualquer locale e não depende do access token (este
     * cliente nunca manda o header Authorization): quem sai pode estar com
     * o JWT vencido, ou sem nenhum, numa aba que acabou de abrir.
     */
    public function testLogoutWorksInAnyLocaleWithoutTheAccessToken(): void
    {
        $this->makeUser('no-jwt@example.com');
        $this->login('no-jwt@example.com');

        $this->client->request('POST', '/en/api/logout');

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->sessionCodesFor('no-jwt@example.com'));
    }

    public function testLogoutWithoutTheCookieIsABadRequest(): void
    {
        $this->client->request('POST', '/en/api/logout');

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame(['code' => 400, 'message' => 'No refresh_token found.'], $this->responseData($this->client));
    }

    public function testLogoutOnlyAcceptsPost(): void
    {
        $this->client->request('GET', '/en/api/logout');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    // ------------------------------------------------------------------

    private function makeUser(string $email): User
    {
        $user = UserTestBuilder::create()
            ->withEmail($email)
            ->withPassword('placeholder')
            ->verified()
            ->build();

        $user->setPassword(
            static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD),
        );

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function login(string $email): void
    {
        $this->postJson($this->client, '/api/login_check', [
            'email' => $email,
            'password' => self::PASSWORD,
        ]);
    }

    /**
     * O cookie do refresh token que a última resposta mandou (criado ou
     * apagado), ou null.
     */
    private function responseCookie(): ?Cookie
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === self::COOKIE) {
                return $cookie;
            }
        }

        return null;
    }

    /**
     * Troca o cookie do refresh token do navegador de teste por $value (o
     * mesmo host e path que o cookie de verdade tem).
     */
    private function useRefreshCookie(string $value): void
    {
        $cookieJar = $this->client->getCookieJar();
        $cookieJar->clear();
        $cookieJar->set(new BrowserCookie(self::COOKIE, $value, null, '/', 'localhost', true, true, false, 'strict'));
    }

    /**
     * O código da sessão de um cookie (o começo do refresh token).
     */
    private function sessionCodeOf(Cookie $cookie): string
    {
        return explode('.', (string) $cookie->getValue())[0];
    }

    /**
     * Os códigos das sessões de uma conta que estão no banco.
     *
     * @return list<string>
     */
    private function sessionCodesFor(string $email): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $sessions = $entityManager->getRepository(RefreshToken::class)->findBy(['username' => $email]);

        return array_map(
            static fn(RefreshTokenInterface $session): string => (string) $session->getRefreshToken(),
            $sessions,
        );
    }

    /**
     * O "username" (email) do payload de um JWT.
     */
    private function jwtUsername(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        $this->assertCount(3, $parts, 'Not a JWT');

        $payload = json_decode(
            (string) base64_decode(strtr($parts[1], '-_', '+/'), true),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return $payload['username'] ?? null;
    }
}
