<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Security;

use App\Domain\User\ValueObject\Role;
use App\Tests\Helper\ApiAuthenticationTrait;
use App\Tests\Helper\ApiRequestTrait;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Um número que não cabe no banco é um erro de quem pediu (400), e nunca do
 * servidor (500).
 *
 * NOTA (dez/2026): criado na revisão de segurança. Sem login já dava para
 * causar um 500, pelo link de confirmação do email.
 */
final class NumberLimitsApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiAuthenticationTrait;
    use ApiRequestTrait;

    private const string TOO_BIG = '2147483648';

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
     * @return iterable<string, array{string, string}>
     */
    public static function publicProvider(): iterable
    {
        yield 'validate the email link' => ['GET', '/en/api/verify/email/validate?id='.self::TOO_BIG];
        yield 'confirm the email' => ['POST', '/en/api/verify/email?id='.self::TOO_BIG];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function administrationProvider(): iterable
    {
        $account = '/en/api/admin/users/'.self::TOO_BIG;

        yield 'details' => ['GET', $account];
        yield 'delete' => ['DELETE', $account];
        yield 'block' => ['POST', $account.'/block'];
        yield 'unblock' => ['POST', $account.'/unblock'];
        yield 'role' => ['POST', $account.'/role'];
        yield 'verify' => ['POST', $account.'/verify'];
        yield 'resend the verification' => ['POST', $account.'/resend-verification'];
        yield 'end the sessions' => ['DELETE', $account.'/sessions'];
        yield 'end a session' => ['DELETE', '/en/api/admin/users/1/sessions/'.self::TOO_BIG];
        yield 'end one of the own sessions' => ['DELETE', '/en/api/me/sessions/'.self::TOO_BIG];
        yield 'password resets of an account' => ['GET', '/en/api/reset-password/requests/'.self::TOO_BIG];
        yield 'audit log of an account' => ['GET', '/en/api/admin/audit-log?user_id='.self::TOO_BIG];
        yield 'page of the audit log' => ['GET', '/en/api/admin/audit-log?page='.PHP_INT_MAX];
        yield 'page of the accounts' => ['GET', '/en/api/admin/users?page='.PHP_INT_MAX];
    }

    #[DataProvider('publicProvider')]
    public function testANumberTooBigIsRefusedWithoutALogin(string $method, string $uri): void
    {
        $this->assertRefused($method, $uri);
    }

    #[DataProvider('administrationProvider')]
    public function testANumberTooBigIsRefusedInTheAdministration(string $method, string $uri): void
    {
        $owner = UserTestBuilder::create()->withEmail('owner@example.com')->withPassword('hash')->verified()->build();
        $owner->assignRole(Role::Owner);
        $this->entityManager->persist($owner);
        $this->entityManager->flush();
        $this->authenticateClient($this->client, $owner);

        $this->assertRefused($method, $uri);
    }

    private function assertRefused(string $method, string $uri): void
    {
        $body = ['password' => 'x', 'reason' => 'x', 'role' => 'ROLE_USER'];
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, JSON_THROW_ON_ERROR));

        $error = $this->assertApiError($this->client, Response::HTTP_BAD_REQUEST, 'user_validation_error');
        $this->assertCount(1, $error['errors']);
        $this->assertMatchesRegularExpression('/must be between 1 and \d+$/', $error['errors'][0]);
    }
}
