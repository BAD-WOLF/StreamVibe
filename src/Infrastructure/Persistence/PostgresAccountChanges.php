<?php

declare(strict_types = 1);

namespace App\Infrastructure\Persistence;

use App\Application\Admin\Port\AccountChangesInterface;
use Closure;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Implementação da AccountChangesInterface com uma trava do PostgreSQL, que vale
 * para todos os processos da API e o console, e que o banco solta sozinho no
 * fim da transação.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final readonly class PostgresAccountChanges implements AccountChangesInterface
{
    /**
     * O nome da trava: um número qualquer, que só esta classe usa.
     */
    public const int LOCK = 20261228;

    /**
     * @param \Doctrine\ORM\EntityManagerInterface $entityManager
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function oneAtATime(Closure $change): mixed
    {
        $connection = $this->entityManager->getConnection();

        // A transação é da conexão, e não do EntityManager: uma regra que recusa a
        // mudança (403, 409) a desfaz sem fechar o EntityManager.
        return $connection->transactional(function () use ($connection, $change): mixed {
            $connection->executeStatement('SELECT pg_advisory_xact_lock(:lock)', ['lock' => self::LOCK]);

            // A conta de quem pede foi lida na autenticação, antes da vez dela.
            $this->entityManager->clear();

            return $change();
        });
    }
}
