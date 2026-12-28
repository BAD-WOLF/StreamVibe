<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Infrastructure\Persistence\Repository\SettingOverrideRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * SettingOverrideRepository contra o banco de verdade: gravar, achar pelo
 * nome, trocar o valor, listar por nome e remover.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private SettingOverrideRepositoryInterface $repository;

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->repository = static::getContainer()->get(SettingOverrideRepositoryInterface::class);
        $this->cleanDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanDatabase();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testSaveFindChangeAndRemove(): void
    {
        $this->assertInstanceOf(SettingOverrideRepository::class, $this->repository);

        $this->repository->save(new SettingOverride('LOG_LEVEL', 'debug', false, new DateTimeImmutable('2026-12-24T10:00:00+00:00'), 1, 'owner@example.com'));
        $this->repository->save(new SettingOverride('CORS_ALLOW_ORIGIN', '*', false, new DateTimeImmutable('2026-12-24T11:00:00+00:00'), null, null));
        $this->entityManager->clear();

        $this->assertSame(['CORS_ALLOW_ORIGIN', 'LOG_LEVEL'], array_keys($this->repository->all()));

        $override = $this->repository->findByName('LOG_LEVEL');
        $this->assertInstanceOf(SettingOverride::class, $override);
        $this->assertSame(['debug', false, 1, 'owner@example.com', '2026-12-24T10:00:00+00:00'], [
            $override->value,
            $override->encrypted,
            $override->updatedById,
            $override->updatedByEmail,
            $override->updatedAt->format(DATE_ATOM),
        ]);
        $this->assertNull($this->repository->findByName('MAILER_DSN'));

        $override->change('v1:encrypted', true, new DateTimeImmutable('2026-12-24T12:00:00+00:00'), 2, 'other@example.com');
        $this->repository->save($override);
        $this->entityManager->clear();

        $changed = $this->repository->findByName('LOG_LEVEL');
        $this->assertNotNull($changed);
        $this->assertSame(['v1:encrypted', true, 2], [$changed->value, $changed->encrypted, $changed->updatedById]);

        $this->repository->remove($changed);
        $this->entityManager->clear();

        $this->assertNull($this->repository->findByName('LOG_LEVEL'));
        $this->assertSame(['CORS_ALLOW_ORIGIN'], array_keys($this->repository->all()));
    }

    /**
     * Duas gravações da mesma configuração que não se viram: a segunda recebe 409.
     */
    public function testTheSecondOfTwoSavesAtTheSameMomentIsRefused(): void
    {
        $this->repository->save(new SettingOverride('LOG_LEVEL', 'debug', false, new DateTimeImmutable(), 1, 'owner@example.com'));
        $this->entityManager->clear();

        try {
            $this->repository->save(new SettingOverride('LOG_LEVEL', 'error', false, new DateTimeImmutable(), 2, 'other@example.com'));
            $this->fail('The second save should be refused');
        } catch (BusinessLogicException $exception) {
            $this->assertSame(409, $exception->getCode());
            $this->assertInstanceOf(UniqueConstraintViolationException::class, $exception->getPrevious());
        }
    }

    private function cleanDatabase(): void
    {
        $this->entityManager->createQuery('DELETE FROM '.SettingOverride::class.' override')->execute();
        $this->entityManager->clear();
    }
}
