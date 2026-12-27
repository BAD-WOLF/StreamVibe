<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Admin\Port\UserSessionsInterface;
use App\Domain\Authentication\Entity\RefreshToken;
use App\Domain\User\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Implementação da UserSessionsInterface: as sessões são os refresh tokens
 * da tabela refresh_tokens do gesdinet. O gesdinet guarda o email da conta
 * na coluna `username` e a validade em `valid` (a data em que vence).
 *
 * Encerrar é o mesmo que a troca de senha faz (RefreshTokenRevoker: apaga
 * todos os tokens da conta); a contagem vem antes, só dos que ainda valiam.
 *
 * NOTA (nov/2026): criado com a administração de contas.
 */
final readonly class RefreshTokenSessions implements UserSessionsInterface {
    /**
     * @param \Doctrine\ORM\EntityManagerInterface            $entityManager
     * @param \App\Infrastructure\Security\RefreshTokenRevoker $refreshTokenRevoker
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RefreshTokenRevoker $refreshTokenRevoker,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function activeOf(User $user): array {
        /** @var list<\App\Domain\Authentication\Entity\RefreshToken> $sessions */
        $sessions = $this->active($user)
                         ->select('session')
                         ->addSelect('COALESCE(session.rotatedAt, session.createdAt) AS HIDDEN lastUse')
                         ->orderBy('lastUse', 'DESC')
                         ->addOrderBy('session.id', 'DESC')
                         ->getQuery()
                         ->getResult();

        return $sessions;
    }

    /**
     * {@inheritDoc}
     */
    public function revoke(User $user, int $sessionId): bool {
        return (int) $this->entityManager
            ->createQueryBuilder()
            ->delete(RefreshToken::class, 'session')
            ->where('session.id = :id')
            ->andWhere('session.username = :username')
            ->setParameter('id', $sessionId)
            ->setParameter('username', $user->getUserIdentifier())
            ->getQuery()
            ->execute() > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function revokeAllFor(User $user): int {
        $active = (int) $this->active($user)
                             ->select('COUNT(session.id)')
                             ->getQuery()
                             ->getSingleScalarResult();

        $this->refreshTokenRevoker->revokeAllFor($user);

        return $active;
    }

    /**
     * As sessões da conta que ainda valem.
     *
     * @param \App\Domain\User\Entity\User $user
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    private function active(User $user): QueryBuilder {
        return $this->entityManager
            ->createQueryBuilder()
            ->from(RefreshToken::class, 'session')
            ->where('session.username = :username')
            ->andWhere('session.valid > :now')
            ->setParameter('username', $user->getUserIdentifier())
            ->setParameter('now', new DateTime());
    }
}
