<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\AuditLog\List\Request;

use App\Application\Shared\Validation\RecordId;
use App\Domain\Audit\ValueObject\AuditAction;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do ListAuditLogUseCase (GET /admin/audit-log): a página e os
 * filtros da query string (null = sem aquele filtro).
 *
 * - userId (?user_id=): só as entradas dessa conta, a afetada ou a que fez;
 * - search: trecho do email da conta afetada ou da que fez (sem diferenciar
 *   maiúsculas); vazio = sem filtro. Acha também as contas já excluídas;
 * - action: só as entradas dessa ação, um dos valores de AuditAction.
 *
 * NOTA (nov/2026): criado com a administração de contas.
 *
 * NOTA (dez/2026): setting_changed e setting_reset na lista de ações (as
 * configurações do owner). A mensagem de ação inválida lista as ações do
 * AuditAction; a lista escrita à mão tinha ficado para trás. userId também
 * acha o que a conta fez, e o search é novo.
 */
final class ListAuditLogRequest
{
    /**
     * @param int         $page
     * @param int|null    $userId
     * @param string|null $search
     * @param string|null $action
     */
    public function __construct(
        #[Assert\Range(notInRangeMessage: 'Page must be between {{ min }} and {{ max }}', min: 1, max: 1_000_000)]
        public private(set) int $page = 1 {
            /**
             * @return int
             */ get => $this->page;
        },
        #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
        public private(set) ?int $userId = null {
            /**
             * @return int|null
             */ get => $this->userId;
        },
        #[Assert\Length(max: 180, maxMessage: 'Search cannot be longer than {{ limit }} characters')]
        public private(set) ?string $search = null {
            /**
             * @return string|null
             */ get => $this->search;
        },
        #[Assert\Choice(callback: [AuditAction::class, 'values'], message: 'Action must be one of: {{ choices }}')]
        public private(set) ?string $action = null {
            /**
             * @return string|null
             */ get => $this->action;
        },
    ) {
    }
}
