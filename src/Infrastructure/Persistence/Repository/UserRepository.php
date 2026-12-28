<?php
declare(strict_types = 1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Exception\UserAlreadyExistsException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Domain\User\ValueObject\Role;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends ServiceEntityRepository<User>
 *
 * NOTA (out/2026): save() traduz a violação do índice único de email
 * (UNIQ_IDENTIFIER_EMAIL) em UserAlreadyExistsException (409). O
 * RegisterUserUseCase já confere o email antes de criar o usuário, mas
 * dois cadastros simultâneos com o mesmo email passavam os dois pela
 * conferência e o segundo estourava no banco — 500 com a mensagem do
 * PostgreSQL no log. É o repositório (Infrastructure) que conhece o
 * Doctrine, então a tradução fica aqui, e o Domain/Application só veem a
 * exceção de domínio.
 *
 * NOTA (nov/2026): findPage() e countActiveWithRole(), da administração de
 * contas. Os dois em SQL nativo: o filtro de papel olha dentro da coluna
 * roles (JSON), e o DQL não tem operador para isso.
 *
 * NOTA (dez/2026): UserLoaderInterface: o login e o JWT procuram a conta por
 * findByEmail(), com o email em qualquer maiúscula.
 */
final class UserRepository extends ServiceEntityRepository implements
    UserRepositoryInterface,
    UserLoaderInterface,
    PasswordUpgraderInterface
{
    /**
     * @param \Doctrine\Persistence\ManagerRegistry              $registry
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        ManagerRegistry $registry,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     *
     * @param \Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface $user
     * @param string                                                              $newHashedPassword
     *
     * @return void
     */
    #[\Override]
    public function upgradePassword(
        PasswordAuthenticatedUserInterface $user,
        string $newHashedPassword,
    ): void {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(
                sprintf(
                    $this->translator->trans(
                        'Instances of "%s" are not supported.',
                    ),
                    $user::class,
                ),
            );
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     * @param bool                         $flush
     *
     * @return void
     *
     * @throws \App\Domain\Exception\UserAlreadyExistsException
     */
    #[\Override]
    public function save(User $user, bool $flush = true): void
    {
        $this->getEntityManager()->persist($user);

        if (!$flush) {
            return;
        }

        try {
            $this->getEntityManager()->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new UserAlreadyExistsException(
                message: $this->translator->trans('A user with this email already exists'),
                previous: $exception,
                context: ['email' => $user->getEmail()],
            );
        }
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     * @param bool                         $flush
     *
     * @return void
     */
    #[\Override]
    public function remove(User $user, bool $flush = true): void
    {
        $this->getEntityManager()->remove($user);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @param string $email
     *
     * @return \App\Domain\User\Entity\User|null
     */
    #[\Override]
    public function findByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => User::normalizeEmail($email)]);
    }

    /**
     * A conta de um login ou de um JWT (provider app_user_provider,
     * config/packages/security.yaml).
     *
     * @param string $identifier o email
     *
     * @return \App\Domain\User\Entity\User|null
     */
    #[\Override]
    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findByEmail($identifier);
    }

    /**
     * @param int $id
     *
     * @return \App\Domain\User\Entity\User|null
     */
    #[\Override]
    public function findById(int $id): ?User
    {
        return $this->find($id);
    }

    /**
     * @return list<\App\Domain\User\Entity\User>
     */
    #[\Override]
    public function findAll(): array
    {
        return parent::findAll();
    }

    /**
     * @return list<\App\Domain\User\Entity\User>
     */
    #[\Override]
    public function findVerifiedUsers(): array
    {
        return $this->createQueryBuilder('u')
                    ->andWhere('u.isVerified = :verified')
                    ->setParameter('verified', true)
                    ->orderBy('u.id', 'ASC')
                    ->getQuery()
                    ->getResult();
    }

    /**
     * @return list<\App\Domain\User\Entity\User>
     */
    #[\Override]
    public function findUnverifiedUsers(): array
    {
        return $this->createQueryBuilder('u')
                    ->andWhere('u.isVerified = :verified')
                    ->setParameter('verified', false)
                    ->orderBy('u.id', 'ASC')
                    ->getQuery()
                    ->getResult();
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function findPage(
        int $page,
        int $perPage,
        ?string $search,
        ?Role $role,
        ?bool $verified,
        ?bool $blocked,
    ): array {
        [$where, $parameters] = $this->filters($search, $role, $verified, $blocked);

        $mapping = new ResultSetMappingBuilder($this->getEntityManager());
        $mapping->addRootEntityFromClassMetadata(User::class, 'u');

        /** @var list<\App\Domain\User\Entity\User> $users */
        $users = $this->getEntityManager()
            ->createNativeQuery(
                sprintf(
                    'SELECT %s FROM "user" u%s ORDER BY u.id DESC LIMIT %d OFFSET %d',
                    $mapping->generateSelectClause(),
                    $where,
                    $perPage,
                    ($page - 1) * $perPage,
                ),
                $mapping,
            )
            ->setParameters($parameters)
            ->getResult();

        return ['users' => $users, 'total' => $this->countMatching($where, $parameters)];
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function countActiveWithRole(Role $role): int
    {
        [$where, $parameters] = $this->filters(null, $role, null, false);

        return $this->countMatching($where, $parameters);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function countByRole(DateTimeImmutable $weekAgo, DateTimeImmutable $monthAgo): array
    {
        $highestRole = '';
        $parameters = ['week' => $weekAgo->format('Y-m-d H:i:s'), 'month' => $monthAgo->format('Y-m-d H:i:s')];

        foreach (array_reverse(Role::cases()) as $role) {
            if ($role !== Role::User) {
                $parameters[$role->name] = json_encode([$role->value], JSON_THROW_ON_ERROR);
                $highestRole .= sprintf(" WHEN CAST(u.roles AS JSONB) @> CAST(:%s AS JSONB) THEN '%s'", $role->name, $role->value);
            }
        }

        $sql = sprintf(<<<'SQL'
            SELECT CASE%s ELSE '%s' END AS role,
                   COUNT(*) AS total,
                   COUNT(*) FILTER (WHERE u.is_verified) AS verified,
                   COUNT(*) FILTER (WHERE u.blocked_at IS NOT NULL) AS blocked,
                   COUNT(*) FILTER (WHERE u.created_at >= :week) AS created_week,
                   COUNT(*) FILTER (WHERE u.created_at >= :month) AS created_month,
                   COUNT(*) FILTER (WHERE u.last_login_at >= :week) AS logged_in_week,
                   COUNT(*) FILTER (WHERE u.last_login_at >= :month) AS logged_in_month
            FROM "user" u
            GROUP BY 1
            SQL, $highestRole, Role::User->value);

        /** @var array<string, array{total: int, verified: int, blocked: int, created_week: int, created_month: int, logged_in_week: int, logged_in_month: int}> $byRole */
        $byRole = $this->getEntityManager()->getConnection()->fetchAllAssociativeIndexed($sql, $parameters);

        return $byRole;
    }

    /**
     * O WHERE (vazio sem filtros) e os parâmetros dele.
     *
     * - search: trecho do email, sem diferenciar maiúsculas (% e _ valem
     *   como texto); só com dígitos, também o id exato;
     * - role: o papel é o mais alto da lista (Role::highestOf()). Para
     *   ROLE_DEV, a lista tem ROLE_DEV e não tem ROLE_ADMIN nem ROLE_OWNER;
     *   para ROLE_USER, não tem nenhum dos três;
     * - verified e blocked: is_verified e blocked_at (bloqueada = tem data).
     *
     * @param string|null                            $search
     * @param \App\Domain\User\ValueObject\Role|null $role
     * @param bool|null                              $verified
     * @param bool|null                              $blocked
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function filters(?string $search, ?Role $role, ?bool $verified, ?bool $blocked): array
    {
        [$conditions, $parameters] = self::searchFilter($search ?? '');

        if ($role !== null) {
            [$roleConditions, $roleParameters] = self::roleFilter($role);
            $conditions = [...$conditions, ...$roleConditions];
            $parameters += $roleParameters;
        }

        if ($verified !== null) {
            $conditions[] = $verified ? 'u.is_verified = TRUE' : 'u.is_verified = FALSE';
        }

        if ($blocked !== null) {
            $conditions[] = $blocked ? 'u.blocked_at IS NOT NULL' : 'u.blocked_at IS NULL';
        }

        return [$conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions), $parameters];
    }

    /**
     * @param string $search
     *
     * @return array{0: list<string>, 1: array<string, string>}
     */
    private static function searchFilter(string $search): array
    {
        if ($search === '') {
            return [[], []];
        }

        $parameters = ['search' => '%'.addcslashes($search, '%_\\').'%'];

        return ctype_digit($search)
            ? [['(u.email ILIKE :search OR CAST(u.id AS TEXT) = :id)'], $parameters + ['id' => $search]]
            : [['u.email ILIKE :search'], $parameters];
    }

    /**
     * @param \App\Domain\User\ValueObject\Role $role
     *
     * @return array{0: list<string>, 1: array<string, string>}
     */
    private static function roleFilter(Role $role): array
    {
        $conditions = [];
        $parameters = [];

        foreach (Role::cases() as $candidate) {
            if ($candidate === Role::User || !$candidate->includes($role)) {
                continue;
            }

            $parameter = 'role_'.strtolower($candidate->name);
            $parameters[$parameter] = json_encode([$candidate->value], JSON_THROW_ON_ERROR);
            $contains = sprintf('CAST(u.roles AS JSONB) @> CAST(:%s AS JSONB)', $parameter);
            $conditions[] = $candidate === $role ? $contains : sprintf('NOT (%s)', $contains);
        }

        return [$conditions, $parameters];
    }

    /**
     * Quantas contas passam no WHERE de filters() (o count() herdado do
     * EntityRepository só aceita critérios de igualdade).
     *
     * @param string                $where
     * @param array<string, string> $parameters
     *
     * @return int
     */
    private function countMatching(string $where, array $parameters): int
    {
        $total = $this->getEntityManager()
                      ->getConnection()
                      ->fetchOne(sprintf('SELECT COUNT(*) FROM "user" u%s', $where), $parameters);

        return is_numeric($total) ? (int) $total : 0;
    }
}
