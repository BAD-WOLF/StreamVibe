<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Authentication\Entity\RefreshToken;
use App\Domain\User\Entity\User;
use App\Infrastructure\Security\RefreshTokenCodec;
use App\Infrastructure\Security\RotatingRefreshTokenManager;
use App\Tests\Helper\DatabaseTestTrait;
use DateTime;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * RotatingRefreshTokenManager no banco: a troca do token, o prazo do
 * anterior e o que encerra uma sessão.
 *
 * NOTA (dez/2026): criado com a troca de token que aguenta várias abas.
 */
final class RotatingRefreshTokenManagerTest extends KernelTestCase
{
    use DatabaseTestTrait;
    use ClockSensitiveTrait;

    private RotatingRefreshTokenManager $sessions;

    private MockClock $clock;

    private User $user;

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $clock = self::mockTime();
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;

        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->setupTestDatabase();

        $sessions = static::getContainer()->get(RefreshTokenManagerInterface::class);
        self::assertInstanceOf(RotatingRefreshTokenManager::class, $sessions, 'the manager of the bundle is not decorated');
        $this->sessions = $sessions;

        $this->user = new User();
        $this->user->setEmail('ana@example.com');
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheDatabaseNeverHasTheToken(): void
    {
        $token = $this->sessions->open($this->user);

        $rows = $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM refresh_tokens');

        self::assertCount(1, $rows);
        self::assertSame(32, strlen((string) $rows[0]['refresh_token']));
        self::assertFalse(in_array($token, $rows[0], true));
        self::assertNull($this->sessions->get((string) $rows[0]['refresh_token']), 'the row alone opens a session');
    }

    /**
     * Várias abas (ou um F5) com o mesmo token: a primeira troca, e todas
     * recebem o mesmo token novo, que vale.
     */
    public function testWhoArrivesWithTheSameTokenGetsTheSameNewOne(): void
    {
        $first = $this->sessions->open($this->user);

        $new = $this->sessions->rotate($first);
        $this->clock->sleep(RefreshToken::GRACE_SECONDS);

        self::assertNotNull($new);
        self::assertNotSame($first, $new);
        self::assertSame($new, $this->rotateInAnotherRequest($first));
        self::assertNotNull($this->rotateInAnotherRequest($new));
        self::assertSame(1, $this->sessionCount());
    }

    /**
     * O token copiado: quem chega com um já trocado, depois do prazo,
     * derruba a sessão, e o atual também deixa de valer.
     */
    public function testATokenUsedAgainAfterTheGraceEndsTheSession(): void
    {
        $first = $this->sessions->open($this->user);
        $new = $this->sessions->rotate($first);
        self::assertNotNull($new);

        $this->clock->sleep(RefreshToken::GRACE_SECONDS + 1);

        self::assertNull($this->rotateInAnotherRequest($first));
        self::assertNull($this->rotateInAnotherRequest($new));
        self::assertSame(0, $this->sessionCount());
    }

    /**
     * Um pedido atrasado, de duas trocas atrás, dentro do prazo: não entra,
     * mas também não derruba quem está usando.
     */
    public function testALateRequestIsRefusedWithoutEndingTheSession(): void
    {
        $first = $this->sessions->open($this->user);
        $second = $this->sessions->rotate($first);
        self::assertNotNull($second);
        $third = $this->rotateInAnotherRequest($second);
        self::assertNotNull($third);

        self::assertNull($this->rotateInAnotherRequest($first));
        self::assertNotNull($this->rotateInAnotherRequest($third));
    }

    /**
     * O login encerra a sessão do cookie mesmo com um token já trocado: se
     * alguém o copiou e está usando, para aqui.
     */
    public function testClosingWorksWithAnyTokenOfTheSession(): void
    {
        $first = $this->sessions->open($this->user);
        $second = $this->sessions->rotate($first);
        self::assertNotNull($second);

        $this->entityManager->clear();
        $this->sessions->close($first);

        self::assertNull($this->rotateInAnotherRequest($second));
        self::assertSame(0, $this->sessionCount());
    }

    public function testATokenThatWasNotSignedHereChangesNothing(): void
    {
        $token = $this->sessions->open($this->user);
        [$code] = explode('.', $token);
        $forged = new RefreshTokenCodec('another-secret')->write($code, 1);

        self::assertNull($this->rotateInAnotherRequest($forged));
        $this->sessions->close($forged);

        self::assertNotNull($this->rotateInAnotherRequest($token));
    }

    /**
     * Cada renovação empurra o fim da sessão; as que venceram saem no
     * próximo login da conta, e as de outra conta ficam.
     */
    public function testTheSessionLastsWhileItIsUsedAndTheExpiredOnesLeave(): void
    {
        $other = new User();
        $other->setEmail('bia@example.com');
        $this->sessions->open($other);
        $token = $this->sessions->open($this->user);
        $this->entityManager->createQuery('UPDATE ' . RefreshToken::class . ' s SET s.valid = :past')
            ->execute(['past' => new DateTime('-1 day')]);

        self::assertNotNull($this->rotateInAnotherRequest($token));
        $this->entityManager->clear();
        $session = $this->entityManager->getRepository(RefreshToken::class)->findOneBy(['username' => 'ana@example.com']);
        self::assertTrue($session?->isValid());

        $this->entityManager->createQuery('UPDATE ' . RefreshToken::class . ' s SET s.valid = :past')
            ->execute(['past' => new DateTime('-1 day')]);
        $this->sessions->open($this->user);

        self::assertSame(1, $this->sessionCount('ana@example.com'));
        self::assertSame(1, $this->sessionCount('bia@example.com'));
    }

    /**
     * Cada requisição tem o próprio EntityManager: sem o clear(), a sessão
     * viria da memória, com o número de antes.
     */
    private function rotateInAnotherRequest(string $token): ?string
    {
        $this->entityManager->clear();

        return $this->sessions->rotate($token);
    }

    private function sessionCount(string $email = 'ana@example.com'): int
    {
        return $this->entityManager->getRepository(RefreshToken::class)->count(['username' => $email]);
    }
}
