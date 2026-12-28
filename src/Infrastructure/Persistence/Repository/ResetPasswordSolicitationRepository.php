<?php
declare(strict_types = 1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Authentication\Entity\ResetPasswordSolicitation;
use App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface;
use App\Domain\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface;
use SymfonyCasts\Bundle\ResetPassword\Persistence\Repository\ResetPasswordRequestRepositoryTrait;
use SymfonyCasts\Bundle\ResetPassword\Persistence\ResetPasswordRequestRepositoryInterface as SymfonyResetPasswordRequestRepositoryInterface;
use DateTime;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * @extends ServiceEntityRepository<ResetPasswordSolicitation>
 *
 * Implementa as duas interfaces: a do Domain (o que a aplicação usa) e a
 * do ResetPasswordBundle (createResetPasswordRequest(),
 * findResetPasswordRequest()... — o que o bundle usa).
 *
 * NOTA (out/2026): ganhou removeExpiredRequestsFor() (limpeza por
 * usuário, com uma query). Os métodos do bundle saíram da interface do
 * Domain, mas continuam aqui.
 */
final class ResetPasswordSolicitationRepository extends ServiceEntityRepository implements
    ResetPasswordSolicitationRepositoryInterface,
    SymfonyResetPasswordRequestRepositoryInterface
{
    use ResetPasswordRequestRepositoryTrait;

    /**
     * @param \Doctrine\Persistence\ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ResetPasswordSolicitation::class);
    }

    /**
     * @param \App\Domain\Authentication\Entity\ResetPasswordSolicitation $resetPasswordRequest
     * @param bool                                                        $flush
     *
     * @return void
     */
    #[\Override]
    public function save(
        ResetPasswordSolicitation $resetPasswordRequest,
        bool $flush = false,
    ): void {
        $this->getEntityManager()->persist($resetPasswordRequest);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     *
     * @return \App\Domain\Authentication\Entity\ResetPasswordSolicitation|null
     */
    #[\Override]
    public function findByUser(User $user): ?ResetPasswordSolicitation
    {
        return $this->findOneBy(['user' => $user], ['id' => 'DESC']);
    }

    /**
     * @param string $selector
     *
     * @return \App\Domain\Authentication\Entity\ResetPasswordSolicitation|null
     */
    #[\Override]
    public function findBySelector(string $selector): ?ResetPasswordSolicitation
    {
        return $this->findOneBy(['selector' => $selector]);
    }

    /**
     * Required by SymfonyCasts ResetPasswordBundle
     * Create a new ResetPasswordSolicitation object.
     *
     * @param object             $user        always our User (App\Domain\User\Entity\User)
     * @param \DateTimeInterface $expiresAt
     * @param string             $selector    A non-hashed random string used to fetch a request from persistence
     * @param string             $hashedToken The hashed token used to verify a reset request
     *
     * @return \App\Domain\Authentication\Entity\ResetPasswordSolicitation
     */
    #[\Override]
    public function createResetPasswordRequest(
        object $user,
        DateTimeInterface $expiresAt,
        string $selector,
        string $hashedToken,
    ): ResetPasswordSolicitation {
        if (!$user instanceof User) {
            throw new InvalidArgumentException(sprintf('Expected a "%s", got "%s".', User::class, get_debug_type($user)));
        }

        return new ResetPasswordSolicitation(
            $user,
            $expiresAt,
            $selector,
            $hashedToken,
        );
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     *
     * @return list<\App\Domain\Authentication\Entity\ResetPasswordSolicitation>
     */
    #[\Override]
    public function findActiveRequestsForUser(User $user): array
    {
        return $this->createQueryBuilder('r')
                    ->andWhere('r.user = :user')
                    ->andWhere('r.expiresAt > :now')
                    ->setParameter('user', $user)
                    ->setParameter('now', new DateTime())
                    ->orderBy('r.requestedAt', 'DESC')
                    ->getQuery()
                    ->getResult();
    }

    /**
     * @param \SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface $resetPasswordRequest
     *
     * @return void
     */
    #[\Override]
    public function persistResetPasswordRequest(
        ResetPasswordRequestInterface $resetPasswordRequest,
    ): void {
        $this->getEntityManager()->persist($resetPasswordRequest);
        $this->getEntityManager()->flush();
    }

    /**
     * @param string $selector
     *
     * @return \App\Domain\Authentication\Entity\ResetPasswordSolicitation|null
     */
    #[\Override]
    public function findResetPasswordRequest(
        string $selector,
    ): ?ResetPasswordSolicitation {
        return $this->findOneBy(['selector' => $selector]);
    }

    // Required methods by SymfonyCasts\Bundle\ResetPassword

    /**
     * @param object $user
     *
     * @return \DateTimeInterface|null
     */
    #[\Override]
    public function getMostRecentNonExpiredRequestDate(
        object $user,
    ): ?DateTimeInterface {
        /** @var array{requestedAt: \DateTimeInterface}|null $result */
        $result = $this->createQueryBuilder('r')
                       ->select('r.requestedAt')
                       ->andWhere('r.user = :user')
                       ->andWhere('r.expiresAt > :now')
                       ->setParameter('user', $user)
                       ->setParameter('now', new DateTime())
                       ->orderBy('r.requestedAt', 'DESC')
                       ->setMaxResults(1)
                       ->getQuery()
                       ->getOneOrNullResult();

        return $result === null ? null : $result['requestedAt'];
    }

    /**
     * Um link foi usado ou cancelado: todos os da conta deixam de valer, como
     * no repositório do próprio bundle.
     *
     * NOTA (dez/2026): apagava só o pedido do link. Agora cada pedido manda um
     * link novo, e os outros continuariam trocando a senha de novo.
     *
     * @param \SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface $resetPasswordRequest
     *
     * @return void
     */
    #[\Override]
    public function removeResetPasswordRequest(
        ResetPasswordRequestInterface $resetPasswordRequest,
    ): void {
        $this->createQueryBuilder('r')
             ->delete()
             ->where('r.user = :user')
             ->setParameter('user', $resetPasswordRequest->getUser())
             ->getQuery()
             ->execute();
    }

    /**
     * @param \App\Domain\Authentication\Entity\ResetPasswordSolicitation $resetPasswordRequest
     * @param bool                                                        $flush
     *
     * @return void
     */
    #[\Override]
    public function remove(
        ResetPasswordSolicitation $resetPasswordRequest,
        bool $flush = false,
    ): void {
        $this->getEntityManager()->remove($resetPasswordRequest);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return int
     */
    #[\Override]
    public function removeExpiredResetPasswordRequests(): int
    {
        return $this->removeExpiredRequests();
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function removeExpiredRequestsFor(User $user): int
    {
        return $this->createQueryBuilder('r')
                    ->delete()
                    ->where('r.user = :user')
                    ->andWhere('r.expiresAt < :now')
                    ->setParameter('user', $user)
                    ->setParameter('now', new DateTime())
                    ->getQuery()
                    ->execute();
    }

    /**
     * @return int
     */
    #[\Override]
    public function removeExpiredRequests(): int
    {
        return $this->createQueryBuilder('r')
                    ->delete()
                    ->where('r.expiresAt < :now')
                    ->setParameter('now', new DateTime())
                    ->getQuery()
                    ->execute();
    }
}
