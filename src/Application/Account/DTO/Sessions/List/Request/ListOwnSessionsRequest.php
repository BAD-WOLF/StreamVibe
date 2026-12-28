<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\List\Request;

use App\Application\Shared\Validation\RecordId;

/**
 * Entrada do ListOwnSessionsUseCase (GET /me/sessions): o usuário do JWT e a
 * sessão de que o JWT saiu. Os dois vêm do controller, nunca da URL.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class ListOwnSessionsRequest
{
    /**
     * @param int      $userId
     * @param int|null $currentSessionId null quando o JWT não é de uma sessão (os do console)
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
