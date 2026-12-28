<?php

declare(strict_types = 1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SettingOverride>
 * Os overrides das configurações (tabela setting_override).
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideRepository extends ServiceEntityRepository implements SettingOverrideRepositoryInterface
{
    /**
     * @param \Doctrine\Persistence\ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SettingOverride::class);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function all(): array
    {
        $overrides = [];

        foreach ($this->findBy([], ['name' => 'ASC']) as $override) {
            $overrides[$override->name] = $override;
        }

        return $overrides;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function findByName(string $name): ?SettingOverride
    {
        return $this->findOneBy(['name' => $name]);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function save(SettingOverride $override, bool $flush = true): void
    {
        $this->getEntityManager()->persist($override);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function remove(SettingOverride $override, bool $flush = true): void
    {
        $this->getEntityManager()->remove($override);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
