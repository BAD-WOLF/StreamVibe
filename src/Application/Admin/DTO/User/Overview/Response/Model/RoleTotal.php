<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\User\Overview\Response\Model;

/**
 * Quantas contas têm um papel (`roles` do resumo das contas):
 *
 *     {"role": "ROLE_ADMIN", "total": 3}
 *
 * NOTA (dez/2026): criada na revisão da fase 2.
 */
final class RoleTotal
{
    /**
     * @param string $role
     * @param int    $total
     */
    public function __construct(
        public private(set) string $role {
            /**
             * @return string
             */ get => $this->role;
        },
        public private(set) int $total {
            /**
             * @return int
             */ get => $this->total;
        },
    ) {
    }
}
