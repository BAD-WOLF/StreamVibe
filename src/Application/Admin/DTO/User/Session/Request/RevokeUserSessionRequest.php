<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\User\Session\Request;

use App\Application\Shared\Validation\RecordId;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do RevokeUserSessionUseCase (DELETE
 * /admin/users/{userId}/sessions/{sessionId}).
 *
 * O id da conta e o da sessão vêm da URL; o do admin (actorId), do usuário do JWT —
 * nunca do corpo. Quem pode administrar qual conta é regra do
 * UserAdministrationPolicy, aplicada no UseCase.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final class RevokeUserSessionRequest
{
    /**
     * @param int $userId    a conta (URL)
     * @param int $sessionId a sessão (URL)
     * @param int $actorId   o admin (usuário do JWT)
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
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) int $actorId {
            /**
             * @return int
             */ get => $this->actorId;
        },
    ) {
    }
}
