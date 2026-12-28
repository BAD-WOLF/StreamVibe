<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\RevokeOthers\Request;

use App\Application\Shared\Validation\RecordId;

/**
 * Entrada do RevokeOtherSessionsUseCase (DELETE /me/sessions): o usuário do JWT e a
 * sessão que fica aberta, a de que o JWT saiu.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class RevokeOtherSessionsRequest
{
    /**
     * @param int      $userId
     * @param int|null $currentSessionId null quando o JWT não é de uma sessão: nenhuma fica
     */
    public function __construct(
        #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
        public private(set) int $userId {
            /**
             * @return int
             */ get => $this->userId;
        },
        public private(set) ?int $currentSessionId {
            /**
             * @return int|null
             */ get => $this->currentSessionId;
        },
    ) {
    }
}
