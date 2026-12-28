<?php

declare(strict_types=1);

namespace App\Tests\Application\Api\Authentication;

use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Domain\Exception\RateLimitExceededException;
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
 * As rotas públicas de conta não dizem quem tem conta: a resposta é a mesma
 * para um email sem conta, para uma conta que ainda não confirmou o email e
 * para uma pronta. O que muda vai para a caixa de entrada.
 *
 * NOTA (dez/2026): criado na revisão de segurança da fase 6. O cadastro e o
 * reenvio respondiam 409 para uma conta pronta, e a troca de senha, 403 para
 * uma sem confirmar.
 */
final class AccountPrivacyApiTest extends WebTestCase
{
    use DatabaseTestTrait;
    use ApiRequestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();

        foreach (['ready@example.com' => true, 'pending@example.com' => false] as $email => $verified) {
            $this->entityManager->persist(
                UserTestBuilder::create()->withEmail($email)->withPassword('hashed_password_123')->verified($verified)->build(),
            );
        }

        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    /**
     * Rota e o assunto do email que cada conta recebe (null = nenhum email).
     *
     * @return iterable<string, array{string, array{nobody: string|null, pending: string|null, ready: string|null}}>
     */
    public static function routeProvider(): iterable
    {
        yield 'register' => [
            '/en/api/register',
            [
                'nobody' => 'Please confirm your email address',
                'pending' => 'Please confirm your email address',
                'ready' => 'You already have an account',
            ],
        ];
        yield 'resend verification' => [
            '/en/api/resend-verification',
            [
                'nobody' => null,
                'pending' => 'Please confirm your email address',
                'ready' => 'You already have an account',
            ],
        ];
        yield 'reset password' => [
            '/en/api/reset-password',
            [
                'nobody' => null,
                'pending' => 'Password Reset Request - StreamVibe',
                'ready' => 'Password Reset Request - StreamVibe',
            ],
        ];
    }

    /**
     * @param array<string, string|null> $subjects
     */
    #[DataProvider('routeProvider')]
    public function testTheAnswerIsTheSameForEveryAddress(string $uri, array $subjects): void
    {
        $answers = [];

        foreach ($subjects as $account => $subject) {
            $this->postJson($this->client, $uri, [
                'email' => $account.'@example.com',
                'password' => 'SecurePassword123!',
                'agreeTerms' => true,
            ]);

            $response = $this->client->getResponse();
            $answers[] = [
                $response->getStatusCode(),
                $response->getContent(),
                array_diff($response->headers->keys(), ['date', 'x-debug-token', 'x-debug-token-link']),
            ];

            $emails = $this->getMailerMessages();
            $this->assertCount($subject === null ? 0 : 1, $emails, "emails to {$account}");

            if ($subject !== null) {
                $this->assertEmailAddressContains($emails[0], 'to', $account.'@example.com');
                $this->assertEmailSubjectContains($emails[0], $subject);
            }
        }

        $this->assertSame(Response::HTTP_ACCEPTED, $answers[0][0]);
        $this->assertSame(['expires_in' => 3600], json_decode((string) $answers[0][1], true)['data']);
        $this->assertSame([$answers[0], $answers[0], $answers[0]], $answers);
    }

    public function testRegisteringAReadyAccountChangesNothingInIt(): void
    {
        $this->postJson($this->client, '/en/api/register', [
            'email' => 'ready@example.com',
            'password' => 'SecurePassword123!',
            'agreeTerms' => true,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $email = $this->getMailerMessages()[0];
        $this->assertEmailHtmlBodyContains($email, '/en/auth"');
        $this->assertEmailHtmlBodyNotContains($email, 'verify-email');
        $this->assertEmailTextBodyNotContains($email, 'This link expires in');

        $user = $this->reload('ready@example.com');
        $this->assertTrue($user->isVerified());
        $this->assertSame('hashed_password_123', $user->getPassword());
        $this->assertEntityCount(User::class, 2);
    }

    /**
     * @param array<string, string|null> $subjects
     */
    #[DataProvider('routeProvider')]
    public function testTooManyRequestsAreRefusedWithTheTimeToWait(string $uri, array $subjects): void
    {
        $limiter = $this->createMock(AccountRequestLimiterInterface::class);
        $limiter->expects($this->once())
            ->method('attempt')
            ->with('nobody@example.com')
            ->willThrowException(new RateLimitExceededException(
                message: 'Too many emails requested. Wait a while and try again.',
                context: ['retry_after' => 1200],
            ));
        static::getContainer()->set(AccountRequestLimiterInterface::class, $limiter);

        $this->postJson($this->client, $uri, [
            'email' => 'nobody@example.com',
            'password' => 'SecurePassword123!',
            'agreeTerms' => true,
        ]);

        $this->assertApiError($this->client, Response::HTTP_TOO_MANY_REQUESTS, 'rate_limit_exceeded_error');
        $this->assertResponseHeaderSame('Retry-After', '1200');
        $this->assertEmailCount(0);
    }

    /**
     * A situação de uma conta era pública, pelo número dela.
     */
    public function testTheStatusOfAnAccountIsNotPublicAnymore(): void
    {
        $this->client->request('GET', '/en/api/verify/email/status/1');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function reload(string $email): User
    {
        $user = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findByEmail($email);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }
}
