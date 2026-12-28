<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\User\Overview\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Quantas contas numa data recente (`created` e `logged_in` do resumo das
 * contas):
 *
 *     {"last_7_days": 7, "last_30_days": 30}
 *
 * NOTA (dez/2026): criada na revisão da fase 2.
 */
final class RecentAccounts
{
    /**
     * @param int $last7Days
     * @param int $last30Days
     */
    public function __construct(
        #[SerializedName('last_7_days')]
        public private(set) int $last7Days {
            /**
             * @return int
             */ get => $this->last7Days;
        },
        #[SerializedName('last_30_days')]
        public private(set) int $last30Days {
            /**
             * @return int
             */ get => $this->last30Days;
        },
    ) {
    }
}
