<?php

declare(strict_types = 1);

namespace App\Application\Admin\UseCase\User\Overview;

use App\Application\Admin\DTO\User\Overview\Response\GetUsersOverviewResponse;
use App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts;
use App\Application\Admin\DTO\User\Overview\Response\Model\RoleTotal;
use App\Application\Authentication\Port\UserSessionsInterface;
use App\Domain\User\Repository\UserRepositoryInterface;
use App\Domain\User\ValueObject\Role;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * O resumo das contas (GET /admin/users/overview, ROLE_ADMIN): quantas há,
 * em que estado, com que papel, quantas são novas e quantas entraram há
 * pouco.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final readonly class GetUsersOverviewUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface $userRepository
     * @param \App\Application\Authentication\Port\UserSessionsInterface   $sessions
     * @param \Symfony\Contracts\Translation\TranslatorInterface   $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private UserSessionsInterface $sessions,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\Admin\DTO\User\Overview\Response\GetUsersOverviewResponse
     */
    public function execute(): GetUsersOverviewResponse
    {
        $now = new DateTimeImmutable();
        $byRole = $this->userRepository->countByRole($now->modify('-7 days'), $now->modify('-30 days'));
        $sum = static fn(string $field): int => array_sum(array_column($byRole, $field));

        return GetUsersOverviewResponse::success(
            total: $sum('total'),
            verified: $sum('verified'),
            blocked: $sum('blocked'),
            activeSessions: $this->sessions->countActive(),
            created: new RecentAccounts($sum('created_week'), $sum('created_month')),
            loggedIn: new RecentAccounts($sum('logged_in_week'), $sum('logged_in_month')),
            roles: array_map(
                static fn(Role $role): RoleTotal => new RoleTotal($role->value, $byRole[$role->value]['total'] ?? 0),
                Role::cases(),
            ),
            message: $this->translator->trans('Accounts overview retrieved successfully'),
        );
    }
}
