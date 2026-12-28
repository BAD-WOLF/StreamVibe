<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Authentication;

use App\Domain\User\Entity\User;
use App\Infrastructure\Persistence\Repository\UserRepository;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * API tests for user registration endpoint
 *
 * Tests the complete registration flow through HTTP interface
 * following the testing pyramid principles for application tests.
 *
 * NOTA: RegisterUserRequest passou a exigir agreeTerms=true
 * (Assert\IsTrue, default false). Os payloads abaixo foram atualizados
 * para incluir esse campo sempre que o teste não é especificamente sobre
 * ele — do contrário toda validação falhava com "You must agree to the
 * terms and conditions" antes mesmo de exercitar o cenário pretendido.
 *
 * NOTA 2 (out/2026):
 * - A resposta de sucesso agora sai pelo auto-mapping:
 *   {"success": true, "data": {"expires_in": 3600}, "message": "..."}.
 *   testRegistrationResponseFormat() fixa esse contrato (antes o JSON era
 *   o toArray() do DTO, sem envelope).
 * - Entraram os casos de tipo errado no JSON ({"email": 123},
 *   {"agreeTerms": ["sim"]}, corpo que é uma lista): antes viravam
 *   TypeError no construtor do RegisterUserRequest — 500.
 */
final class RegistrationApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private const string ENDPOINT = "/en/api/register";

    private UserRepository $userRepository;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        // UserRepository é um serviço privado (ServiceEntityRepository) e o
        // container de teste inlina/remove serviços privados não
        // referenciados diretamente, causando ServiceNotFoundException.
        // O EntityManager usa o localizador de repositórios interno do
        // Doctrine, que não depende de visibilidade pública no container.
        $this->userRepository = $this->entityManager->getRepository(User::class);

        $this->setupTestDatabase();
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testSuccessfulRegistration(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "newuser@example.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertResponseHeaderSame("content-type", "application/json");

        // Verify user was created in database
        $user = $this->userRepository->findByEmail("newuser@example.com");
        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals("newuser@example.com", $user->getEmail());
        $this->assertFalse($user->isVerified());
        $this->assertNotEmpty($user->getPassword());

        // Verify confirmation email was sent
        $this->assertEmailCount(1);
        $messages = $this->getMailerMessages();
        $this->assertEmailAddressContains(
            $messages[0],
            "to",
            "newuser@example.com",
        );
        $this->assertEmailSubjectContains($messages[0], "confirm your email");
    }

    public function testRegistrationWithInvalidEmail(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "invalid-email",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        // NOTA: UserValidationException responde 400 (o status vem do
        // código da própria exceção no ExceptionListener), não 422.
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
        $this->assertEmailCount(0);
    }

    public function testRegistrationWithMissingEmail(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationWithMissingPassword(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "test@example.com",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationWithWeakPassword(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "test@example.com",
            "password" => "123", // Too short
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        // NOTA: mesmo motivo do teste de email inválido — 400, não 422.
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationWithoutAcceptingTheTerms(): void
    {
        $this->postJson($this->client, self::ENDPOINT, [
            "email" => "terms@example.com",
            "password" => "SecurePassword123!",
        ]);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame(["Terms of use: You must agree to the terms and conditions"], $error["errors"]);
        $this->assertEntityCount(User::class, 0);
    }

    /**
     * O mesmo email com outra maiúscula é a mesma conta.
     *
     * NOTA (dez/2026): a resposta não diz mais que a conta existe (era 409);
     * quem fica sabendo é o dono do email (AccountPrivacyApiTest).
     */
    public function testRegistrationWithTheSameEmailInAnotherCaseIsTheSameAccount(): void
    {
        $this->userRepository->save(
            UserTestBuilder::create()
                           ->withEmail('ana@example.com')
                           ->withPassword('hashed_password')
                           ->verified()
                           ->build(),
        );

        $this->postJson($this->client, self::ENDPOINT, [
            'email' => 'Ana@Example.com',
            'password' => 'NewPassword123!',
            'agreeTerms' => true,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertEntityCount(User::class, 1);
        $this->assertEmailSubjectContains($this->getMailerMessages()[0], 'You already have an account');
    }

    public function testRegistrationWithEmptyPayload(): void
    {
        // Arrange
        $client = $this->client;

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            "{}",
        );

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationWithMalformedJson(): void
    {
        // Arrange
        $client = $this->client;

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            '{"email": "test@example.com", "password": "password"', // Malformed JSON
        );

        // Assert
        $error = $this->assertApiError($client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame("Invalid request body", $error["message"]);
        $this->assertEntityCount(User::class, 0);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function wrongTypeProvider(): iterable
    {
        yield "email as a number" => [
            ["email" => 123, "password" => "SecurePassword123!", "agreeTerms" => true],
            "Email: This value should be of type string.",
        ];
        yield "password as a list" => [
            ["email" => "types@example.com", "password" => ["SecurePassword123!"], "agreeTerms" => true],
            "Password: This value should be of type string.",
        ];
        yield "agreeTerms as text" => [
            ["email" => "types@example.com", "password" => "SecurePassword123!", "agreeTerms" => "sim"],
            "AgreeTerms: This value should be of type bool.",
        ];
    }

    /**
     * Antes: TypeError no construtor do RegisterUserRequest (strict_types)
     * e 500 "internal_error".
     *
     * @param array<array-key, mixed> $payload
     */
    #[DataProvider("wrongTypeProvider")]
    public function testRegistrationWithAWrongTypeInTheJsonIsA400(array $payload, string $expectedError): void
    {
        $this->postJson($this->client, self::ENDPOINT, $payload);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame([$expectedError], $error["errors"]);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationWithAJsonListIsA400(): void
    {
        $this->postJson($this->client, self::ENDPOINT, '["types@example.com", "SecurePassword123!"]');

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, "user_validation_error");
        $this->assertSame("Invalid request body", $error["message"]);
    }

    public function testRegistrationWithWrongContentType(): void
    {
        // Arrange
        $client = $this->client;

        // Act - Send form data instead of JSON
        $client->request("POST", self::ENDPOINT, [
            "email" => "test@example.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ]);

        // Assert - Should handle form data gracefully or return appropriate error
        $response = $client->getResponse();
        $this->assertTrue(
            $response->getStatusCode() === Response::HTTP_BAD_REQUEST ||
            $response->getStatusCode() ===
            Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
        );
    }

    public function testRegistrationResponseFormat(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "format@example.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame("content-type", "application/json");

        $responseData = json_decode((string) $client->getResponse()->getContent(), true);

        // Verify response structure: envelope + data (RegisterUserOutput)
        $this->assertIsArray($responseData);
        $this->assertSame(["success", "data", "message"], array_keys($responseData));
        $this->assertTrue($responseData["success"]);
        $this->assertSame(["expires_in" => 3600], $responseData["data"]);
        $this->assertIsString($responseData["message"]);
        $this->assertNotEmpty($responseData["message"]);
    }

    public function testRegistrationWithSpecialCharactersInEmail(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "user+test@example.com", // Valid email with special chars
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        $user = $this->userRepository->findByEmail("user+test@example.com");
        $this->assertNotNull($user);
        $this->assertEquals("user+test@example.com", $user->getEmail());
    }

    public function testRegistrationValidatesEmailLength(): void
    {
        // Arrange - Email too long
        $longEmail = str_repeat("a", 250) . "@example.com";
        $client = $this->client;
        $registrationData = [
            "email" => $longEmail,
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        // Assert
        // NOTA: mesmo motivo dos outros casos de UserValidationException — 400, não 422.
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertEntityCount(User::class, 0);
    }

    public function testRegistrationHandlesUnicodeCharacters(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "tëst@éxãmplê.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act
        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        // Assert - Should either accept or reject gracefully
        // NOTA: mesmo motivo dos outros — UserValidationException é 400, não 422.
        $response = $client->getResponse();
        $this->assertTrue(
            $response->getStatusCode() === Response::HTTP_ACCEPTED ||
            $response->getStatusCode() === Response::HTTP_BAD_REQUEST,
        );

        if ($response->getStatusCode() === Response::HTTP_ACCEPTED) {
            $user = $this->userRepository->findByEmail("tëst@éxãmplê.com");
            $this->assertNotNull($user);
        }
    }

    public function testRegistrationPerformanceWithValidData(): void
    {
        // Arrange
        $client = $this->client;
        $registrationData = [
            "email" => "performance@example.com",
            "password" => "SecurePassword123!",
            "agreeTerms" => true,
        ];

        // Act - Measure registration time
        $start = microtime(true);

        $client->request(
            "POST",
            self::ENDPOINT,
            [],
            [],
            ["CONTENT_TYPE" => "application/json"],
            json_encode($registrationData, JSON_THROW_ON_ERROR),
        );

        $end = microtime(true);
        $duration = $end - $start;

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertLessThan(
            2.0,
            $duration,
            "Registration should complete within 2 seconds",
        );

        // Verify user was created
        $user = $this->userRepository->findByEmail("performance@example.com");
        $this->assertNotNull($user);
    }
}
