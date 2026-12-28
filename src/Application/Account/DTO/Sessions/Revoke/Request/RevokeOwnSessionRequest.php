<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\Revoke\Request;

use App\Application\Shared\Validation\RecordId;

/**
 * Entrada do RevokeOwnSessionUseCase (DELETE /me/sessions/{sessionId}): a sessão
 * vem da URL; a conta, do usuário do JWT.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class RevokeOwnSessionRequest
{
    /**
     * @param int $userId    o usuário do JWT
     * @param int $sessionId a sessão (URL)
     */
    public function __construct(
        #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
        public private(set) int $userId {
            /**
             * @return int
             */ get => $this->userId;
        },
        #[RecordId(message: 'Session ID must be between {{ min }} and {{ max }}')]
        public private(set) int $sessionId {
            /**
             * @return int
             */ get => $this->sessionId;
        },
    ) {
    }
}
