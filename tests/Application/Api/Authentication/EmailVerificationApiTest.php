<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Authentication;

use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Authentication\EmailVerification\Verify\VerifyEmailEntryPoint;
use App\Infrastructure\Persistence\Repository\UserRepository;
use App\Infrastructure\Security\ConfirmationLinkAddress;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\Generator\VerifyEmailTokenGenerator;
use SymfonyCasts\Bundle\VerifyEmail\Util\VerifyEmailQueryUtility;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelper;

/**
 * API tests for the email verification endpoints (public):
 *
 * - POST /{locale}/api/verify/email?expires=&id=&signature=&token= {password}
 * - GET /{locale}/api/verify/email/validate?expires=&id=&signature=&token=
 *
 * O link é gerado com o VerifyEmailHelper, como no EmailVerifier (aqui dá
 * para escolher a validade).
 *
 * NOTA (out/2026): até aqui só o UserRegistrationFlowTest abria o link (o
 * caminho feliz). Nenhum teste cobria link adulterado, usuário
 * inexistente — que respondia 500, porque o catch (Exception) do
 * EmailVerificationController capturava o próprio UserNotFoundException —
 * nem a conferência do link (que respondia sempre valid=false).
 *
 * NOTA (dez/2026): confirmar pede a senha do cadastro, e sem um link
 * autêntico a resposta é a mesma exista a conta ou não. A consulta pública
 * de status saiu. O link do email vale em qualquer endereço e idioma.
 */
final class EmailVerificationApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private const string PASSWORD = "SecurePassword123!";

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

    // ------------------------------------------------------------------
    // POST /verify/email
    // ------------------------------------------------------------------

    public function testTheLinkAndThePasswordVerifyTheEmail(): void
    {
        $user = $this->makeUser("verify-me@example.com", verified: false);

        $this->postJson($this->client, $this->signedLink($user), ["password" => self::PASSWORD]);

        $this->assertResponseIsSuccessful();
        $data = $this->responseData($this->client);
        $this->assertSame(["already_verified" => false], $data["data"]);
        $this->assertSame("Email verified successfully", $data["message"]);
        $this->assertTrue($this->reloadUser("verify-me@example.com")->isVerified());
    }

    /**
     * Alguém cadastrou o email de outra pessoa: ela recebe o link, mas não
     * sabe a senha, e a conta não passa a valer com um clique.
     */
    public function testTheLinkAloneIsNotEnough(): void
    {
        $user = $this->makeUser("victim@example.com", verified: false);

        $this->postJson($this->client, $this->signedLink($user), ["password" => "NotTheOneOfTheSignUp1!"]);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame(["Password: This is not the password of your account"], $error["errors"]);
        $this->assertFalse($this->reloadUser("victim@example.com")->isVerified());

        $this->postJson($this->client, $this->signedLink($user), []);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame(["Password: Password cannot be blank"], $error["errors"]);
        $this->assertFalse($this->reloadUser("victim@example.com")->isVerified());
    }

    public function testOpeningTheLinkDoesNotVerify(): void
    {
        $user = $this->makeUser("scanner@example.com", verified: false);

        $this->client->request("GET", $this->signedLink($user));

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertFalse($this->reloadUser("scanner@example.com")->isVerified());
    }

    public function testUsingTheLinkAgainIsNotAnError(): void
    {
        $user = $this->makeUser("already@example.com", verified: true);

        foreach ([3600, -60] as $lifetime) {
            $this->postJson($this->client, $this->signedLink($user, $lifetime), ["password" => "anything"]);

            $this->assertResponseIsSuccessful();
            $this->assertSame(["already_verified" => true], $this->responseData($this->client)["data"]);
        }
    }

    public function testAnExpiredLinkDoesNotVerify(): void
    {
        $user = $this->makeUser("late@example.com", verified: false);

        $this->postJson($this->client, $this->signedLink($user, lifetime: -60), ["password" => self::PASSWORD]);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "invalid_verification_link_error");
        $this->assertSame("The link to verify your email has expired. Please request a new link.", $error["message"]);
        $this->assertFalse($this->reloadUser("late@example.com")->isVerified());
    }

    /**
     * O email mandado de verdade, com o cadastro por um endereço (o IP do WSL) e
     * a confirmação por outro, em outro idioma. Antes: "link inválido".
     */
    public function testTheLinkOfTheEmailWorksAtAnotherAddressAndInAnotherLanguage(): void
    {
        $this->client->request("POST", "http://172.24.176.65:8000/pt_BR/api/register", [], [], ["CONTENT_TYPE" => "application/json"], json_encode([
            "email" => "two-addresses@example.com",
            "password" => self::PASSWORD,
            "agreeTerms" => true,
        ], JSON_THROW_ON_ERROR));
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame(1, preg_match('#/pt_BR/auth/verify-email\?([^"]+)#', (string) $email->getHtmlBody(), $link));

        $this->client->request("GET", "http://localhost/es/api/verify/email/validate?".$link[1]);
        $this->assertTrue($this->responseData($this->client)["data"]["valid"]);

        $this->postJson($this->client, "http://localhost/en/api/verify/email?".$link[1], ["password" => self::PASSWORD]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->reloadUser("two-addresses@example.com")->isVerified());
    }

    /**
     * Antes: 404 para um número sem conta e "já confirmada" para uma conta
     * pronta, sem conferir o link.
     */
    public function testAForgedLinkAnswersTheSameForEveryAccount(): void
    {
        $answers = [];

        foreach ([
            $this->makeUser("pending@example.com", verified: false)->getId(),
            $this->makeUser("ready@example.com", verified: true)->getId(),
            999999,
        ] as $id) {
            $query = http_build_query(["expires" => time() + 3600, "id" => $id, "signature" => "forged", "token" => "forged"]);

            $this->postJson($this->client, "/en/api/verify/email?".$query, ["password" => self::PASSWORD]);
            $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "invalid_verification_link_error");
            $verify = $this->responseData($this->client)["error"];

            $this->client->request("GET", "/en/api/verify/email/validate?".$query);
            $this->assertResponseIsSuccessful();
            $answers[] = [$verify, $this->responseData($this->client)];
        }

        $this->assertSame(["valid" => false, "already_verified" => false, "email" => null], $answers[0][1]["data"]);
        $this->assertSame([$answers[0], $answers[0], $answers[0]], $answers);
    }

    public function testMissingIdIsA400(): void
    {
        $this->postJson($this->client, "/en/api/verify/email", ["password" => self::PASSWORD]);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame(["User ID: User ID must be between 1 and 2147483647"], $error["errors"]);
    }

    public function testNonNumericIdIsA400(): void
    {
        $this->postJson($this->client, "/en/api/verify/email?id=abc", ["password" => self::PASSWORD]);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertFalse($this->responseData($this->client)["success"]);
    }

    // ------------------------------------------------------------------
    // GET /verify/email/validate
    // ------------------------------------------------------------------

    /**
     * Antes respondia sempre valid=false: conferia a URL da própria
     * consulta (/verify/email/validate), não a do link.
     */
    public function testValidateConfirmsAGoodLinkWithoutVerifying(): void
    {
        $user = $this->makeUser("validate@example.com", verified: false);

        $this->client->request("GET", "/en/api/verify/email/validate?".$this->queryOf($this->signedLink($user)));

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ["valid" => true, "already_verified" => false, "email" => "validate@example.com"],
            $this->responseData($this->client)["data"],
        );
        $this->assertFalse($this->reloadUser("validate@example.com")->isVerified());
    }

    public function testValidateOfAnExpiredLinkOnlyTellsAboutAReadyAccount(): void
    {
        $pending = $this->makeUser("expired@example.com", verified: false);
        $this->client->request("GET", "/en/api/verify/email/validate?".$this->queryOf($this->signedLink($pending, lifetime: -60)));
        $this->assertSame(
            ["valid" => false, "already_verified" => false, "email" => null],
            $this->responseData($this->client)["data"],
        );

        $ready = $this->makeUser("expired-ready@example.com", verified: true);
        $this->client->request("GET", "/en/api/verify/email/validate?".$this->queryOf($this->signedLink($ready, lifetime: -60)));
        $this->assertSame(
            ["valid" => true, "already_verified" => true, "email" => "expired-ready@example.com"],
            $this->responseData($this->client)["data"],
        );
    }

    public function testValidateIgnoresALocaleInTheQuery(): void
    {
        $user = $this->makeUser("validate-locale@example.com", verified: false);

        $this->client->request(
            "GET",
            "/en/api/verify/email/validate?".$this->queryOf($this->signedLink($user))."&_locale=xx",
        );

        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->responseData($this->client)["data"]["valid"]);
    }

    private function makeUser(string $email, bool $verified): User
    {
        $user = UserTestBuilder::create()
            ->withEmail($email)
            ->withPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(new User(), self::PASSWORD))
            ->verified($verified)
            ->build();

        $this->userRepository->save($user);

        return $user;
    }

    /**
     * Busca o usuário no container atual: o KernelBrowser reinicia o
     * kernel a cada requisição (ver NOTA 7 do UserRegistrationFlowTest).
     */
    private function reloadUser(string $email): User
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)
            ->findByEmail($email);

        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * @param int $lifetime segundos; negativo para um link que já venceu
     */
    private function signedLink(User $user, int $lifetime = 3600): string
    {
        $secret = static::getContainer()->getParameter("kernel.secret");

        $link = new VerifyEmailHelper(
            new ConfirmationLinkAddress(),
            new UriSigner($secret, "signature"),
            new VerifyEmailQueryUtility(),
            new VerifyEmailTokenGenerator($secret),
            $lifetime,
        )->generateSignature(
            VerifyEmailEntryPoint::ROUTE_NAME,
            (string) $user->getId(),
            (string) $user->getEmail(),
            ["id" => $user->getId()],
        )->getSignedUrl();

        return "/en/api/verify/email?".$this->queryOf($link);
    }

    private function queryOf(string $link): string
    {
        return (string) parse_url($link, PHP_URL_QUERY);
    }
}
