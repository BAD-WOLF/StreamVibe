<?php

declare(strict_types = 1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\Audit\Repository\AuditLogRepositoryInterface;
use App\Domain\Audit\ValueObject\AuditAction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLogEntry>
 *
 * O log de auditoria (tabela audit_log): só grava e lê.
 *
 * NOTA (nov/2026): criado com a administração de contas.
 */
final class AuditLogRepository extends ServiceEntityRepository implements AuditLogRepositoryInterface
{
    /**
     * @param \Doctrine\Persistence\ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLogEntry::class);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function save(AuditLogEntry $entry, bool $flush = true): void
    {
        $this->getEntityManager()->persist($entry);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function findPage(int $page, int $perPage, ?int $userId, ?string $search, ?AuditAction $action): array
    {
        $filtered = $this->createQueryBuilder('entry');

        if ($userId !== null) {
            $filtered->andWhere('entry.targetUserId = :userId OR entry.actorId = :userId')
                     ->setParameter('userId', $userId);
        }

        if ($search !== null && $search !== '') {
            $filtered->andWhere('LOWER(entry.targetEmail) LIKE :search OR LOWER(entry.actorEmail) LIKE :search')
                     ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        if ($action !== null) {
            $filtered->andWhere('entry.action = :action')
                     ->setParameter('action', $action->value);
        }

        $total = (int) (clone $filtered)
            ->select('COUNT(entry.id)')
            ->getQuery()
            ->getSingleScalarResult();

        /** @var list<\App\Domain\Audit\Entity\AuditLogEntry> $entries */
        $entries = $filtered
            ->orderBy('entry.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return ['entries' => $entries, 'total' => $total];
    }
}
