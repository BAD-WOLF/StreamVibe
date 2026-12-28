<?php

declare(strict_types = 1);

namespace App\Application\Admin\DTO\User\Session\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do RevokeUserSessionUseCase (DELETE
 * /admin/users/{userId}/sessions/{sessionId}):
 *
 *     {"user_id": 42, "session_id": 9}
 *
 * session_id: a sessão encerrada; o navegador dela precisa de um login novo.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
final class RevokeUserSessionResponse
{
    /**
     * @param int         $userId
     * @param int         $sessionId
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('user_id')]
        public private(set) int $userId {
            /**
             * @return int
             */ get => $this->userId;
        },
        #[SerializedName('session_id')]
        public private(set) int $sessionId {
            /**
             * @return int
             */ get => $this->sessionId;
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
     * @param int         $userId
     * @param int         $sessionId
     * @param string|null $message
     *
     * @return self
     */
    public static function success(
        int $userId,
        int $sessionId,
        ?string $message = null,
    ): self {
        return new self(userId: $userId, sessionId: $sessionId, message: $message);
    }
}
