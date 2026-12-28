<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Authentication;

use App\Domain\User\Entity\User;
use App\Infrastructure\Persistence\Repository\UserRepository;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * End-to-end test for the complete user registration flow
 *
 * NOTA 1: RegisterUserRequest exige agreeTerms=true (Assert\IsTrue, default
 * false). Payloads atualizados para incluir esse campo.
 *
 * NOTA 2: o remetente é 'noreply@streamvibe.com' (StreamVibe). Desde
 * out/2026 vem dos parâmetros app.mailer.sender_address/sender_name
 * (config/services.yaml), usados pelo EmailVerifier — antes era texto
 * fixo no RegisterUserUseCase.
 *
 * NOTA 3 (dez/2026): cadastrar de novo um email responde o mesmo que da
 * primeira vez (202). Sem confirmar, a conta passa a ter a senha do último
 * cadastro e o link vai de novo; já confirmada, ela não muda e o dono recebe
 * o aviso de que ela existe.
 *
 * NOTA 4: templates/registration/confirmation_email.html.twig não contém
 * "StreamVibe" em lugar nenhum, e o texto de expiração do link vem de
 * {{ expiresAtMessageKey|trans(...) }} (tradução dinâmica do
 * VerifyEmailBundle, não texto fixo) — asserções ajustadas para verificar
 * apenas conteúdo literal e garantido do template.
 *
 * NOTA 5: assertEmailCount() reflete apenas os emails da última requisição
 * (o KernelBrowser reinicia o kernel a cada $client->request()), não um
 * total acumulado entre requisições — corrigido no teste de reenvio.
 *
 * NOTA 6 (out/2026): a rota de verificação saiu do #[Route] fixo
 * "/api/verify/email" (fora do prefixo de locale) e virou a operação do
 * API Platform /{_locale}/api/verify/email (VerifyEmailEntryPoint). O
 * link do email usa o locale da requisição de cadastro — aqui, en —,
 * e o regex de extração confere isso.
 *
 * NOTA 7: $client->request() reinicializa o kernel por padrão, criando um
 * novo EntityManager no container a cada chamada. Isso torna
 * DatabaseTestTrait::refreshEntity() inseguro para fluxos multi-requisição
 * (ex.: registrar -> verificar): a instância de entidade carregada antes
 * do reboot não é mais reconhecida como "gerenciada" pelo EM real depois
 * dele. Em vez de usar refreshEntity(), buscamos a entidade do zero via o
 * container atual após a segunda requisição.
 */
final class UserRegistrationFlowTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private UserRepository $userRepository;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->userRepository = $this->entityManager->getRepository(User::class);

        $this->setupTestDatabase();
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testCompleteRegistrationAndVerificationFlow(): void
    {
        $client = $this->client;
        $userEmail = "testuser@streamvibe.com";
        $userPassword = "SecureTestPassword123!";

        $registrationData = [
            "email" => $userEmail,
            "password" => $userPassword,
            "agreeTerms" => true,
        ];

        $client->request(
            "POST",
            "/en/api/register",
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        $this->assertEntityCount(User::class, 1);

        $user = $this->userRepository->findByEmail($userEmail);
        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals($userEmail, $user->getEmail());
        $this->assertFalse($user->isVerified());
        $this->assertNotEmpty($user->getPassword());

        $this->assertEmailCount(1);
        $messages = $this->getMailerMessages();
        $confirmationEmail = $messages[0];

        $this->assertEmailAddressContains(
            $confirmationEmail,
            "from",
            "noreply@streamvibe.com",
        );
        $this->assertEmailAddressContains($confirmationEmail, "to", $userEmail);
        $this->assertEmailTextBodyContains(
            $confirmationEmail,
            "This link expires in",
        );

        $verificationUrl = $this->extractVerificationUrlFromEmail(
            $confirmationEmail,
        );
        $this->postJson($client, $verificationUrl, ["password" => $userPassword]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(["already_verified" => false], $this->responseData($client)["data"]);

        // Ver NOTA 7: buscamos o usuário do zero via o container atual em
        // vez de refreshEntity($user), que quebra após o reboot do kernel.
        $currentContainer = static::getContainer();
        $currentEntityManager = $currentContainer->get("doctrine")->getManager();
        $currentUserRepository = $currentEntityManager->getRepository(User::class);

        $verifiedUser = $currentUserRepository->findByEmail($userEmail);
        $this->assertInstanceOf(User::class, $verifiedUser);
        $this->assertTrue($verifiedUser->isVerified());
    }

    /**
     * NOTA (dez/2026): alguém cadastra o email de outra pessoa e espera ela
     * confirmar. Quando ela se cadastra, vale a senha dela, e a do primeiro
     * cadastro não entra.
     */
    public function testAnAccountMadeInTheNameOfSomeoneElseIsNotTakenOver(): void
    {
        $email = "victim@streamvibe.com";
        $register = fn (string $password) => $this->postJson($this->client, "/en/api/register", [
            "email" => $email,
            "password" => $password,
            "agreeTerms" => true,
        ]);

        $register("PasswordOfTheAttacker1!");
        $register("PasswordOfTheVictim2!");
        $link = $this->extractVerificationUrlFromEmail($this->getMailerMessages()[0]);

        $this->postJson($this->client, $link, ["password" => "PasswordOfTheAttacker1!"]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->postJson($this->client, $link, ["password" => "PasswordOfTheVictim2!"]);
        $this->assertResponseIsSuccessful();

        $this->postJson($this->client, "/api/login_check", ["email" => $email, "password" => "PasswordOfTheAttacker1!"]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->postJson($this->client, "/api/login_check", ["email" => $email, "password" => "PasswordOfTheVictim2!"]);
        $this->assertResponseIsSuccessful();
    }

    public function testRegistrationValidationHandlesInvalidData(): void
    {
        $client = $this->client;

        $invalidCases = [
            [
                "data" => [
                    "email" => "invalid-email",
                    "password" => "ValidPass123!",
                    "agreeTerms" => true,
                ],
                "description" => "invalid email format",
            ],
            [
                "data" => [
                    "email" => "valid@email.com",
                    "password" => "123",
                    "agreeTerms" => true,
                ],
                "description" => "password too short",
            ],
            [
                "data" => [
                    "email" => "",
                    "password" => "ValidPass123!",
                    "agreeTerms" => true,
                ],
                "description" => "empty email",
            ],
            [
                "data" => [
                    "email" => "valid@email.com",
                    "password" => "",
                    "agreeTerms" => true,
                ],
                "description" => "empty password",
            ],
        ];

        foreach ($invalidCases as $case) {
            $client = $this->client;
            $client->request(
                "POST",
                "/en/api/register",
                [],
                [],
                ["CONTENT_TYPE" => "application/json"],
                json_encode($case["data"], JSON_THROW_ON_ERROR),
            );

            $this->assertResponseStatusCodeSame(
                Response::HTTP_BAD_REQUEST,
                "Failed validation test for: " . $case["description"],
            );
            $this->assertEntityCount(User::class, 0);
        }
    }

    public function testRegistrationAssignsDefaultUserRole(): void
    {
        $client = $this->client;
        $registrationData = [
            "email" => "roletest@streamvibe.com",
            "password" => "TestPassword123!",
            "agreeTerms" => true,
        ];

        $client->request(
            "POST",
            "/en/api/register",
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $this->assertResponseIsSuccessful();

        $user = $this->userRepository->findByEmail("roletest@streamvibe.com");
        $this->assertInstanceOf(User::class, $user);

        $roles = $user->getRoles();
        $this->assertContains("ROLE_USER", $roles);
        $this->assertCount(1, $roles);
    }

    /**
     * Como o usuário criado na primeira chamada nunca é verificado, a
     * segunda tentativa não é um "conflito de email duplicado" — é o
     * fluxo de reenvio de verificação do RegisterUserUseCase. Ambas as
     * chamadas devem suceder (202), sem criar um segundo registro no
     * banco. assertEmailCount(1) é checado após CADA requisição
     * individualmente, não como total acumulado.
     */
    public function testRepeatedRegistrationWithSameUnverifiedEmailResendsVerification(): void
    {
        $client = $this->client;
        $registrationData = [
            "email" => "multitest@streamvibe.com",
            "password" => "TestPassword123!",
            "agreeTerms" => true,
        ];

        // Primeira tentativa: cria o usuário
        $client->request(
            "POST",
            "/en/api/register",
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertEmailCount(1);
        $this->assertEntityCount(User::class, 1);

        // Segunda tentativa: usuário existe mas não verificado -> reenvia.
        $client = $this->client;
        $client->request(
            "POST",
            "/en/api/register",
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertEntityCount(User::class, 1); // não duplica o usuário
        $this->assertEmailCount(1); // email desta segunda requisição (reenvio)
    }

    public function testRegistrationEmailContentIsCorrect(): void
    {
        $client = $this->client;
        $userEmail = "emailcontent@streamvibe.com";
        $registrationData = [
            "email" => $userEmail,
            "password" => "TestPassword123!",
            "agreeTerms" => true,
        ];

        $client->request(
            "POST",
            "/en/api/register",
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $this->assertResponseIsSuccessful();
        $this->assertEmailCount(1);

        $messages = $this->getMailerMessages();
        $email = $messages[0];

        $this->assertEmailAddressContains(
            $email,
            "from",
            "noreply@streamvibe.com",
        );
        $this->assertEmailAddressContains($email, "to", $userEmail);
        $this->assertEmailSubjectContains($email, "confirm your email");
        $this->assertEmailHtmlBodyContains($email, "Confirm my email");
        $this->assertEmailTextBodyContains($email, "This link expires in");

        $this->assertInstanceOf(Email::class, $email);
        $htmlBody = $email->getHtmlBody();
        $this->assertIsString($htmlBody);
        // NOTA (nov/2026): o link leva à página do front (EmailVerifier).
        $this->assertStringContainsString("/en/auth/verify-email?", $htmlBody);
    }

    /**
     * Sem verificação entre as tentativas, todas sucedem (202) via reenvio.
     * Validamos que não há duplicação de registro no banco, que é a
     * garantia de integridade real que importa aqui.
     */
    public function testRepeatedConcurrentRegistrationDoesNotDuplicateUser(): void
    {
        $email = "concurrent@streamvibe.com";
        $registrationData = [
            "email" => $email,
            "password" => "TestPassword123!",
            "agreeTerms" => true,
        ];

        $clients = [$this->client, $this->client, $this->client];

        $responses = [];
        foreach ($clients as $client) {
            $client->request(
                "POST",
                "/en/api/register",
                [],
                [],
                ["CONTENT_TYPE" => "application/json"],
                json_encode($registrationData, JSON_THROW_ON_ERROR),
            );
            $responses[] = $client->getResponse()->getStatusCode();
        }

        $successCount = count(
            array_filter(
                $responses,
                fn($code) => $code === Response::HTTP_ACCEPTED,
            ),
        );

        $this->assertEquals(
            3,
            $successCount,
            "All attempts succeed while the user remains unverified (resend behavior)",
        );
        $this->assertEntityCount(User::class, 1);
    }

    /**
     * Extract verification URL from email content
     *
     * NOTA (nov/2026): o email leva à página do front
     * ({FRONTEND_UI_DOMAIN}/en/auth/verify-email?...), que chama a API
     * com os mesmos parâmetros. Aqui o teste faz o papel da página: devolve
     * a URL da API (/en/api/verify/email) com a query do link.
     */
    private function extractVerificationUrlFromEmail(RawMessage $email): string
    {
        $this->assertInstanceOf(Email::class, $email);
        $messageBody = $email->getHtmlBody();
        $this->assertIsString($messageBody);

        // Ver NOTA 6: o locale do cadastro (en).
        preg_match(
            '#https?://[^"]+/en/auth/verify-email\?[^"]+#',
            $messageBody,
            $matches,
        );
        $this->assertNotEmpty($matches, "Verification URL not found in email");

        $query = (string) parse_url($matches[0], PHP_URL_QUERY);
        $verificationUrl = "/en/api/verify/email?" . $query;

        parse_str($query, $params);

        $requiredParams = ["expires", "id", "signature", "token"];
        foreach ($requiredParams as $param) {
            $this->assertArrayHasKey(
                $param,
                $params,
                "Missing parameter: {$param}",
            );
        }

        return $verificationUrl;
    }
}

