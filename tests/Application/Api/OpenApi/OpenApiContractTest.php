<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\OpenApi;

use App\Domain\Authentication\Entity\RefreshToken;
use App\Domain\User\Entity\User;
use App\Domain\User\ValueObject\Role;
use App\Infrastructure\ApiPlatform\Authentication\EmailVerification\Verify\VerifyEmailEntryPoint;
use App\Infrastructure\Persistence\Repository\UserRepository;
use App\Tests\Helper\ApiAuthenticationTrait;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * O Swagger documenta o JSON que a API devolve de verdade.
 *
 * Para cada rota, compara os campos documentados na resposta de sucesso
 * (o Output do API Platform: success/data/message, e os campos de `data`)
 * com os campos da resposta real da mesma rota. E, nas rotas com corpo,
 * os campos documentados do corpo com os que o controller lê.
 *
 * Só rotas que não dependem do TMDB, para o teste não depender de rede.
 *
 * NOTA (out/2026): criado com o auto-mapping funcionando. Antes o
 * OutputMapperRegistry nunca chegava aos controllers: o JSON real era o
 * toArray() de cada DTO e os Output models só alimentavam o Swagger — que
 * por isso documentava formatos diferentes do real (ex.: o pedido de troca
 * de senha documentado com envelope e `data`, e devolvido sem envelope,
 * com user_id e request_id no nível de cima). Este teste quebra se os dois
 * voltarem a se separar.
 */
final class OpenApiContractTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

    private KernelBrowser $client;

    /**
     * @var array<string, mixed>
     */
    private array $openApi;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $this->setupTestDatabase();

        $this->client->request("GET", "/en/api/docs.jsonopenapi");
        $this->assertResponseIsSuccessful();
        $this->openApi = $this->responseData($this->client);
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testRegisterMatchesItsDocumentation(): void
    {
        $this->assertDocumentedBody("post", "/{_locale}/api/register", ["email", "password", "agreeTerms"]);

        $this->postJson($this->client, "/en/api/register", [
            "email" => "contract@example.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ]);

        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/register", 202);
    }

    public function testResendVerificationMatchesItsDocumentation(): void
    {
        $this->makeUser("contract-resend@example.com", verified: false);

        $this->assertDocumentedBody("post", "/{_locale}/api/resend-verification", ["email"]);

        $this->postJson($this->client, "/en/api/resend-verification", ["email" => "contract-resend@example.com"]);

        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/resend-verification", 202);
    }

    /**
     * NOTA (dez/2026): no lugar do status público, que saiu.
     */
    public function testVerifyEmailMatchesItsDocumentation(): void
    {
        $user = $this->makeUser("contract-verify@example.com", verified: true);
        $link = static::getContainer()->get(VerifyEmailHelperInterface::class)->generateSignature(
            VerifyEmailEntryPoint::ROUTE_NAME,
            (string) $user->getId(),
            (string) $user->getEmail(),
            ["id" => $user->getId(), "_locale" => "en"],
        )->getSignedUrl();

        $this->assertDocumentedBody("post", "/{_locale}/api/verify/email", ["password"]);
        $this->postJson($this->client, $link, ["password" => "SecurePassword123!"]);
        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/verify/email", 200);

        $this->client->request("GET", str_replace("/verify/email?", "/verify/email/validate?", $link));
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/verify/email/validate", 200);
    }

    public function testPasswordResetFlowMatchesItsDocumentation(): void
    {
        $user = $this->makeUser("contract-reset@example.com", verified: true);

        $this->assertDocumentedBody("post", "/{_locale}/api/reset-password", ["email"]);
        $this->postJson($this->client, "/en/api/reset-password", ["email" => "contract-reset@example.com"]);
        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/reset-password", 202);

        $statusToken = $this->resetTokenFor("contract-status-token@example.com");
        $this->client->request("GET", "/en/api/reset-password/status/".$statusToken);
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/reset-password/status/{token}", 200);

        $cancelToken = $this->resetTokenFor("contract-cancel@example.com");
        $this->assertDocumentedBody("post", "/{_locale}/api/reset-password/cancel", ["token"]);
        $this->postJson($this->client, "/en/api/reset-password/cancel", ["token" => $cancelToken]);
        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/reset-password/cancel", 200);

        $confirmToken = $this->resetTokenFor("contract-confirm@example.com");
        $this->assertDocumentedBody("post", "/{_locale}/api/reset-password/confirm", ["token", "password"]);
        $this->postJson($this->client, "/en/api/reset-password/confirm", [
            "token" => $confirmToken,
            "password" => "BrandNewSecurePassword456!",
        ]);
        $this->assertResponseMatchesDocumentation("post", "/{_locale}/api/reset-password/confirm", 200);

        $this->authenticateClient($this->client, $user);
        $this->client->request("GET", "/en/api/reset-password/requests/".$user->getId());
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/reset-password/requests/{userId}", 200);
    }

    /**
     * NOTA (nov/2026): o GET /me entrou com a sessão em cookie.
     */
    public function testCurrentUserMatchesItsDocumentation(): void
    {
        $this->authenticateClient($this->client, $this->makeUser("contract-me@example.com", verified: true));

        $this->client->request("GET", "/en/api/me");

        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/me", 200);
    }

    /**
     * NOTA (nov/2026): a administração de contas — todas as rotas, na ordem
     * em que um owner as usaria numa conta nova.
     */
    /**
     * Com um login de verdade: só o access token dele leva a sessão.
     */
    public function testOwnSessionsMatchTheirDocumentation(): void
    {
        $user = $this->makeUser("contract-sessions@example.com", verified: true);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, "SecurePassword123!"));
        $this->entityManager->flush();
        $this->postJson($this->client, "/api/login_check", ["email" => "contract-sessions@example.com", "password" => "SecurePassword123!"]);
        $this->client->setServerParameter("HTTP_AUTHORIZATION", "Bearer ".$this->responseData($this->client)["token"]);

        $this->client->request("GET", "/en/api/me/sessions");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/me/sessions", 200);
        $current = $this->responseData($this->client)["data"]["current"];

        $this->client->request("DELETE", "/en/api/me/sessions");
        $this->assertResponseMatchesDocumentation("delete", "/{_locale}/api/me/sessions", 200);

        $this->client->request("DELETE", "/en/api/me/sessions/".$current);
        $this->assertResponseMatchesDocumentation("delete", "/{_locale}/api/me/sessions/{sessionId}", 200);
    }

    public function testAdminRoutesMatchTheirDocumentation(): void
    {
        $owner = $this->makeUser("contract-owner@example.com", verified: true);
        $owner->assignRole(Role::Owner);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $target = $this->makeUser("contract-target@example.com", verified: false);
        $users = "/{_locale}/api/admin/users";
        $user = "{$users}/{userId}";
        $uri = "/en/api/admin/users/".$target->getId();
        $this->authenticateClient($this->client, $owner);

        $this->client->request("GET", "/en/api/admin/users");
        $this->assertResponseMatchesDocumentation("get", $users, 200);

        $this->client->request("GET", "/en/api/admin/users/overview");
        $this->assertResponseMatchesDocumentation("get", "{$users}/overview", 200);

        $session = RefreshToken::createForUserWithTtl("contract", $target, 3600);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        $this->client->request("GET", $uri);
        $this->assertResponseMatchesDocumentation("get", $user, 200);

        $this->client->request("DELETE", "{$uri}/sessions/{$session->getId()}");
        $this->assertResponseMatchesDocumentation("delete", "{$user}/sessions/{sessionId}", 200);

        $this->client->request("POST", "{$uri}/resend-verification");
        $this->assertResponseMatchesDocumentation("post", "{$user}/resend-verification", 200);

        $this->client->request("POST", "{$uri}/verify");
        $this->assertResponseMatchesDocumentation("post", "{$user}/verify", 200);

        $this->assertDocumentedBody("post", "{$user}/block", ["reason"]);
        $this->postJson($this->client, "{$uri}/block", ["reason" => "contract"]);
        $this->assertResponseMatchesDocumentation("post", "{$user}/block", 200);

        $this->client->request("POST", "{$uri}/unblock");
        $this->assertResponseMatchesDocumentation("post", "{$user}/unblock", 200);

        $this->assertDocumentedBody("post", "{$user}/role", ["role"]);
        $this->postJson($this->client, "{$uri}/role", ["role" => "ROLE_DEV"]);
        $this->assertResponseMatchesDocumentation("post", "{$user}/role", 200);

        $this->client->request("DELETE", "{$uri}/sessions");
        $this->assertResponseMatchesDocumentation("delete", "{$user}/sessions", 200);

        $this->client->request("GET", "/en/api/admin/audit-log");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/admin/audit-log", 200);

        $this->client->request("DELETE", $uri);
        $this->assertResponseMatchesDocumentation("delete", $user, 200);
    }

    /**
     * NOTA (nov/2026): o painel do sistema (ROLE_DEV). GET
     * /system/dependencies vai ao TMDB, mas devolve os mesmos campos com ou
     * sem rede (sem resposta, reachable false) — por isso entra aqui. O
     * arquivo de log é um de exemplo, apagado no fim.
     */
    public function testSystemRoutesMatchTheirDocumentation(): void
    {
        $dev = $this->makeUser("contract-dev@example.com", verified: true);
        $dev->assignRole(Role::Dev);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->authenticateClient($this->client, $dev);
        $logs = static::getContainer()->getParameter("kernel.logs_dir");
        if (!is_dir($logs)) {
            mkdir($logs, 0777, true);
        }
        file_put_contents("{$logs}/contract-test.log", "[2026-11-08T10:00:00.000+00:00] app.ERROR: a line\n");

        try {
            foreach (["server", "runtime", "dependencies", "processes", "logs"] as $route) {
                $this->client->request("GET", "/en/api/system/{$route}");
                $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/system/{$route}", 200);
            }

            $this->client->request("GET", "/en/api/system/logs/contract-test.log");
            $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/system/logs/{file}", 200);
        } finally {
            @unlink("{$logs}/contract-test.log");
        }
    }

    /**
     * NOTA (dez/2026): as configurações do owner e a do front.
     */
    public function testSettingsRoutesMatchTheirDocumentation(): void
    {
        $owner = $this->makeUser("contract-settings@example.com", verified: true);
        $owner->assignRole(Role::Owner);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->authenticateClient($this->client, $owner);
        $setting = "/{_locale}/api/owner/settings/{name}";

        $this->client->request("GET", "/en/api/owner/settings");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/owner/settings", 200);

        $this->assertDocumentedBody("post", $setting, ["value"]);
        $this->postJson($this->client, "/en/api/owner/settings/LOG_LEVEL", ["value" => "debug"]);
        $this->assertResponseMatchesDocumentation("post", $setting, 200);

        $this->client->request("DELETE", "/en/api/owner/settings/LOG_LEVEL");
        $this->assertResponseMatchesDocumentation("delete", $setting, 200);

        $this->client->request("GET", "/en/api/settings/front");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/settings/front", 200);

        // NOTA (dez/2026): o par de chaves do JWT. As trocas de verdade estão no OwnerJwtKeyPairApiTest.
        $this->client->request("GET", "/en/api/owner/jwt-keys");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/owner/jwt-keys", 200);
        $this->assertDocumentedBody("post", "/{_locale}/api/owner/jwt-keys/generate", ["password"]);
        $this->assertDocumentedBody("post", "/{_locale}/api/owner/jwt-keys/upload", ["password", "private_key", "public_key", "passphrase"]);
        $this->client->request("GET", "/en/api/owner/vault-keys");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/owner/vault-keys", 200);
        $this->assertDocumentedBody("post", "/{_locale}/api/owner/vault-keys/generate", ["password"]);
        $this->assertDocumentedBody("post", "/{_locale}/api/owner/vault-keys/upload", ["password", "private_key", "public_key"]);
        // NOTA (dez/2026): as personagens. O envio de verdade está no OwnerCharactersApiTest.
        $this->client->request("GET", "/en/api/characters");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/characters", 200);
        $this->assertArrayHasKey("multipart/form-data", $this->openApi["paths"]["/{_locale}/api/owner/characters"]["post"]["requestBody"]["content"]);
    }

    public function testImageRoutesWithoutTmdbMatchTheirDocumentation(): void
    {
        $this->authenticateClient($this->client, $this->makeUser("contract-images@example.com", verified: true));

        $this->client->request("GET", "/en/api/images/sizes");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/images/sizes", 200);

        $this->client->request("GET", "/en/api/images/info/abc.jpg?size=w500");
        $this->assertResponseMatchesDocumentation("get", "/{_locale}/api/images/info/{endpoint}", 200);
    }

    /**
     * Toda operação da API documenta o {_locale} do prefixo.
     */
    public function testEveryOperationDocumentsTheLocale(): void
    {
        foreach ($this->openApi["paths"] as $path => $pathItem) {
            if (!str_starts_with($path, "/{_locale}/api/")) {
                continue;
            }

            foreach ($pathItem as $method => $operation) {
                if (!is_array($operation) || !isset($operation["responses"])) {
                    continue;
                }

                $names = array_column($operation["parameters"] ?? [], "name");
                $this->assertContains("_locale", $names, "{$method} {$path} does not document _locale");
            }
        }
    }

    /**
     * Toda lista documentada diz o que tem dentro: um schema ($ref) ou um
     * único tipo escalar.
     *
     * NOTA (out/2026): pega o caso das listas trailers/teasers/clips do
     * GET /movies/{movieId}/videos, que saíam documentadas como listas de
     * string (o PropertyInfo não via o tipo dos itens) enquanto o JSON real
     * trazia objetos MovieVideo. As rotas de filmes dependem do TMDB e por
     * isso não entram na comparação com a resposta real deste teste.
     */
    public function testEveryDocumentedListSaysWhatItContains(): void
    {
        foreach ($this->openApi["components"]["schemas"] as $schemaName => $schema) {
            foreach ($schema["properties"] ?? [] as $property => $definition) {
                if (!in_array("array", (array) ($definition["type"] ?? []), true)) {
                    continue;
                }

                $items = $definition["items"] ?? [];
                $scalarItems = is_string($items["type"] ?? null)
                    && in_array($items["type"], ["string", "integer", "number", "boolean"], true);

                $this->assertTrue(
                    isset($items['$ref']) || $scalarItems,
                    sprintf(
                        "%s.%s: the documentation does not say what the list contains (%s)",
                        $schemaName,
                        $property,
                        json_encode($items),
                    ),
                );
            }
        }
    }

    /**
     * Compara os campos da última resposta com os documentados.
     */
    private function assertResponseMatchesDocumentation(string $method, string $path, int $status): void
    {
        $this->assertResponseStatusCodeSame($status);
        $actual = $this->responseData($this->client);

        $schema = $this->openApi["paths"][$path][$method]["responses"][$status]["content"]["application/json"]["schema"] ?? null;
        $this->assertIsArray($schema, "{$method} {$path} documents no application/json body for {$status}");

        $documented = $this->properties($schema);
        $this->assertEqualsCanonicalizing(
            array_keys($documented),
            array_keys($actual),
            "{$method} {$path}: documented fields differ from the real response",
        );

        $this->assertArrayHasKey("data", $documented, "{$method} {$path}: no `data` documented");
        $this->assertEqualsCanonicalizing(
            array_keys($this->properties($documented["data"])),
            array_keys($actual["data"]),
            "{$method} {$path}: documented `data` fields differ from the real response",
        );
    }

    /**
     * @param list<string> $expectedFields campos que o controller lê do corpo
     */
    private function assertDocumentedBody(string $method, string $path, array $expectedFields): void
    {
        $schema = $this->openApi["paths"][$path][$method]["requestBody"]["content"]["application/json"]["schema"] ?? null;
        $this->assertIsArray($schema, "{$method} {$path} documents no application/json request body");

        $this->assertEqualsCanonicalizing(
            $expectedFields,
            array_keys($this->properties($schema)),
            "{$method} {$path}: documented request body differs from what the controller reads",
        );
    }

    /**
     * Propriedades de um schema, resolvendo $ref, allOf e anyOf/oneOf
     * (o API Platform usa anyOf para "objeto ou null").
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private function properties(array $schema): array
    {
        if (isset($schema['$ref'])) {
            $name = substr((string) $schema['$ref'], strlen("#/components/schemas/"));
            $this->assertArrayHasKey($name, $this->openApi["components"]["schemas"], "Unknown schema {$name}");

            return $this->properties($this->openApi["components"]["schemas"][$name]);
        }

        $properties = $schema["properties"] ?? [];

        foreach ($schema["allOf"] ?? [] as $part) {
            $properties += $this->properties($part);
        }

        foreach (array_merge($schema["anyOf"] ?? [], $schema["oneOf"] ?? []) as $option) {
            if (($option["type"] ?? null) !== "null") {
                return $properties + $this->properties($option);
            }
        }

        return $properties;
    }

    /**
     * Salva pelo container atual: o KernelBrowser reinicia o kernel a
     * cada requisição, e o token de troca de senha precisa ser gerado no
     * mesmo EntityManager que conhece o usuário (ver NOTA 7 do
     * UserRegistrationFlowTest).
     */
    private function makeUser(string $email, bool $verified): User
    {
        $user = UserTestBuilder::create()
            ->withEmail($email)
            ->withPassword("hashed_password_123")
            ->verified($verified)
            ->build();

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class);
        $userRepository->save($user);

        return $user;
    }

    private function resetTokenFor(string $email): string
    {
        $user = $this->makeUser($email, verified: true);

        return static::getContainer()->get(ResetPasswordHelperInterface::class)
            ->generateResetToken($user)
            ->getToken();
    }
}
