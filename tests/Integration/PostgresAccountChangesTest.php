<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Admin\Port\AccountChangesInterface;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Domain\User\ValueObject\Role;
use App\Infrastructure\Persistence\PostgresAccountChanges;
use App\Tests\Helper\DatabaseTestTrait;
use App\Tests\Helper\UserTestBuilder;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * PostgresAccountChanges no banco, com uma segunda conexão no papel de outro
 * processo da API: uma mudança espera a outra, e lê as contas depois dela.
 *
 * NOTA (dez/2026): criado com a trava das mudanças de conta.
 */
final class PostgresAccountChangesTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private AccountChangesInterface $changes;

    private UserRepositoryInterface $users;

    private Connection $another;

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->setupTestDatabase();

        $this->changes = static::getContainer()->get(AccountChangesInterface::class);
        $this->users = static::getContainer()->get(UserRepositoryInterface::class);
        $this->another = DriverManager::getConnection($this->entityManager->getConnection()->getParams());
    }

    protected function tearDown(): void
    {
        $this->another->close();
        $this->teardownTestDatabase();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAChangeWaitsForTheOneOfAnotherProcess(): void
    {
        $this->another->beginTransaction();
        $this->another->executeStatement('SELECT pg_advisory_xact_lock(?)', [PostgresAccountChanges::LOCK]);
        $this->entityManager->getConnection()->executeStatement("SET lock_timeout = '100ms'");

        try {
            $this->changes->oneAtATime(static fn (): never => self::fail('the change did not wait for its turn'));
        } catch (DriverException $exception) {
            self::assertSame('55P03', $exception->getSQLState(), 'the lock is still taken');
        }

        $this->another->commit();

        self::assertSame([], $this->changes->oneAtATime(fn (): array => $this->users->findAll()));
    }

    public function testTheAccountsAreReadAfterTheTurnComes(): void
    {
        $owner = UserTestBuilder::create()->withEmail('owner@example.com')->withPassword('hashed')->verified(true)->build();
        $owner->assignRole(Role::Owner);
        $this->users->save($owner);
        $id = (int) $owner->getId();

        // a conta muda no banco depois de já ter sido lida (o EntityManager não vê)
        $this->entityManager->getConnection()->executeStatement('UPDATE "user" SET roles = ? WHERE id = ?', ['[]', $id]);
        self::assertSame(Role::Owner, $this->users->findById($id)?->getRole());

        self::assertSame(Role::User, $this->changes->oneAtATime(fn (): ?Role => $this->users->findById($id)?->getRole()));
    }

    public function testARefusedChangeLeavesNothingBehind(): void
    {
        try {
            $this->changes->oneAtATime(function (): never {
                $this->users->save(UserTestBuilder::create()->withEmail('half-way@example.com')->withPassword('hashed')->build());

                throw BusinessLogicException::lastOwner();
            });
        } catch (BusinessLogicException $exception) {
            self::assertSame(409, $exception->getCode());
        }

        self::assertTrue($this->entityManager->isOpen());
        self::assertNotInstanceOf(User::class, $this->users->findByEmail('half-way@example.com'));
    }
}
