<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Language;

use App\Domain\User\Entity\User;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * A API responde (e manda os emails) no idioma de quem pede: o do caminho ou,
 * no login, o do header Accept-Language.
 *
 * NOTA (dez/2026): criado com as traduções. Os outros testes da API pedem em
 * inglês (/en/api/...), que é o texto escrito no código.
 */
final class LanguageApiTest extends WebTestCase
{
    use ApiRequestTrait;
    use DatabaseTestTrait;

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

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function validationProvider(): iterable
    {
        yield 'pt_BR' => ['pt_BR', 'Confira os campos', ['Email: Digite um email válido', 'Termos de uso: Você precisa aceitar os termos de uso']];
        yield 'es' => ['es', 'Revisa los campos', ['Correo: Escribe un correo válido', 'Términos de uso: Debes aceptar los términos de uso']];
        yield 'en' => ['en', 'Multiple validation errors occurred', ['Email: Please provide a valid email address', 'Terms of use: You must agree to the terms and conditions']];
    }

    /**
     * @param list<string> $errors
     */
    #[DataProvider('validationProvider')]
    public function testTheFieldsAndTheirErrors(string $locale, string $message, array $errors): void
    {
        $this->postJson($this->client, "/{$locale}/api/register", ['email' => 'not-an-email', 'password' => 'SecurePassword123!', 'agreeTerms' => false]);

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertSame($message, $error['message']);
        $this->assertSame($errors, $error['errors']);
    }

    /**
     * Uma regra do Symfony sem mensagem nossa (a força da senha) e um texto
     * montado com valores (o que não foi achado).
     */
    public function testTheTextsOfSymfonyAndTheOnesWithValues(): void
    {
        $this->postJson($this->client, '/pt_BR/api/register', ['email' => 'ana@example.com', 'password' => 'aaaaaaaaaaaa', 'agreeTerms' => true]);
        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertStringStartsWith('Senha: A força da senha é muito baixa', $error['errors'][0]);

        $name = str_repeat('0', 32) . '.webp';
        $this->client->request('GET', "/es/api/characters/{$name}");
        $error = $this->assertApiError($this->client, Response::HTTP_NOT_FOUND, 'business_logic_error');
        $this->assertSame("No encontrado: personaje \"{$name}\"", $error['message']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function loginProvider(): iterable
    {
        yield 'pt-BR' => ['pt-BR,pt;q=0.9,en;q=0.8', 'Email ou senha incorretos.'];
        yield 'es' => ['es', 'Correo o contraseña incorrectos.'];
        yield 'a language without translation' => ['ja', 'Invalid credentials.'];
    }

    #[DataProvider('loginProvider')]
    public function testTheLoginHasNoLanguageInThePath(string $acceptLanguage, string $message): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', $acceptLanguage);
        $this->postJson($this->client, '/api/login_check', ['email' => 'nobody@example.com', 'password' => 'WrongPassword123!']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertSame($message, $this->responseData($this->client)['message']);
        $this->assertContains('Accept-Language', $this->client->getResponse()->getVary());
    }

    public function testTheEmailsAndTheirLinks(): void
    {
        $this->postJson($this->client, '/pt_BR/api/register', ['email' => 'ana@example.com', 'password' => 'SecurePassword123!', 'agreeTerms' => true]);
        $this->assertResponseIsSuccessful();
        $email = $this->getMailerMessages()[0];
        $this->assertEmailSubjectContains($email, 'Confirme o seu endereço de email');
        $this->assertEmailHtmlBodyContains($email, 'lang="pt-BR"');
        $this->assertEmailHtmlBodyContains($email, '/pt_BR/auth/verify-email?expires=');
        $this->assertEmailTextBodyContains($email, 'Este link vence em 1 hora.');

        $this->entityManager->persist($this->verifiedUser('bia@example.com'));
        $this->entityManager->flush();
        $this->postJson($this->client, '/es/api/reset-password', ['email' => 'bia@example.com']);
        $this->assertResponseIsSuccessful();
        $email = $this->getMailerMessages()[0];
        $this->assertEmailSubjectContains($email, 'Cambio de contraseña');
        $this->assertEmailHtmlBodyContains($email, '/es/auth/repassword/');
        $this->assertEmailTextBodyContains($email, 'Elegir una contraseña nueva');
    }

    private function verifiedUser(string $email): User
    {
        return UserTestBuilder::create()->withEmail($email)->withPassword('hashed_password_123')->verified()->build();
    }
}
