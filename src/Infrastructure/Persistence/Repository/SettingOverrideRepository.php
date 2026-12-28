<?php

declare(strict_types = 1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends ServiceEntityRepository<SettingOverride>
 * Os overrides das configurações (tabela setting_override).
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideRepository extends ServiceEntityRepository implements SettingOverrideRepositoryInterface
{
    /**
     * @param \Doctrine\Persistence\ManagerRegistry           $registry
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        ManagerRegistry $registry,
        private readonly TranslatorInterface $translator,
    ) {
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
     *
     * NOTA (dez/2026): duas pessoas (ou duas abas) gravando a mesma configuração pela
     * primeira vez, no mesmo instante, davam um erro 500; quem chega depois recebe 409.
     */
    #[\Override]
    public function save(SettingOverride $override, bool $flush = true): void
    {
        $this->getEntityManager()->persist($override);

        if (!$flush) {
            return;
        }

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw BusinessLogicException::changedMeanwhile(
                $this->translator->trans('Someone else changed this setting at the same moment: check it and try again'),
                $exception,
            );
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
