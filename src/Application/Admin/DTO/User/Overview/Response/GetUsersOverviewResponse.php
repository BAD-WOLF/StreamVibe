<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\User\Overview\Response;

use App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do GetUsersOverviewUseCase (GET /admin/users/overview): quantas
 * contas em cada estado.
 *
 *     {"total": 66, "verified": 53, "blocked": 4, "active_sessions": 9,
 *      "created": {"last_7_days": 7, "last_30_days": 30},
 *      "logged_in": {"last_7_days": 38, "last_30_days": 41},
 *      "roles": [{"role": "ROLE_USER", "total": 58}, {"role": "ROLE_DEV", "total": 5}, ...]}
 *
 * - verified / blocked: as outras contas são total menos este número;
 * - created: contas novas. As criadas antes de a data ser registrada só
 *   entram no total;
 * - logged_in: contas cujo último login com senha foi nesse período;
 * - roles: todos os papéis, na ordem da hierarquia, também os sem conta.
 *
 * NOTA (dez/2026): criada na revisão da fase 2.
 */
final class GetUsersOverviewResponse
{
    /**
     * @param int                                                                         $total
     * @param int                                                                         $verified
     * @param int                                                                         $blocked
     * @param int                                                                         $activeSessions
     * @param \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts    $created
     * @param \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts    $loggedIn
     * @param list<\App\Application\Admin\DTO\User\Overview\Response\Model\RoleTotal>   $roles
     * @param string|null                                                                 $message
     */
    public function __construct(
        public private(set) int $total {
            /**
             * @return int
             */ get => $this->total;
        },
        public private(set) int $verified {
            /**
             * @return int
             */ get => $this->verified;
        },
        public private(set) int $blocked {
            /**
             * @return int
             */ get => $this->blocked;
        },
        #[SerializedName('active_sessions')]
        public private(set) int $activeSessions {
            /**
             * @return int
             */ get => $this->activeSessions;
        },
        public private(set) RecentAccounts $created {
            /**
             * @return \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts
             */ get => $this->created;
        },
        #[SerializedName('logged_in')]
        public private(set) RecentAccounts $loggedIn {
            /**
             * @return \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts
             */ get => $this->loggedIn;
        },
        public private(set) array $roles {
            /**
             * @return list<\App\Application\Admin\DTO\User\Overview\Response\Model\RoleTotal>
             */ get => $this->roles;
        },
        #[Ignore]
        public private(set) ?string $message = null {
            /**
             * @return string|null
             */ get => $this->message;
        },
    ) {
    }

    /**
     * @param int                                                                         $total
     * @param int                                                                         $verified
     * @param int                                                                         $blocked
     * @param int                                                                         $activeSessions
     * @param \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts    $created
     * @param \App\Application\Admin\DTO\User\Overview\Response\Model\RecentAccounts    $loggedIn
     * @param list<\App\Application\Admin\DTO\User\Overview\Response\Model\RoleTotal>   $roles
     * @param string|null                                                                 $message
     *
     * @return self
     */
    public static function success(
        int $total,
        int $verified,
        int $blocked,
        int $activeSessions,
        RecentAccounts $created,
        RecentAccounts $loggedIn,
        array $roles,
        ?string $message = null,
    ): self {
        return new self(total: $total, verified: $verified, blocked: $blocked, activeSessions: $activeSessions, created: $created, loggedIn: $loggedIn, roles: $roles, message: $message);
    }
}
