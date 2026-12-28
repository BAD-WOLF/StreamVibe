<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\Revoke\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do RevokeOwnSessionUseCase (DELETE /me/sessions/{sessionId}):
 *
 *     {"session_id": 9}
 *
 * session_id: a sessão encerrada; o navegador dela precisa de um login novo.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class RevokeOwnSessionResponse
{
    /**
     * @param int         $sessionId
     * @param string|null $message
     */
    public function __construct(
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
     * @param int         $sessionId
     * @param string|null $message
     *
     * @return self
     */
    public static function success(int $sessionId, ?string $message = null): self
    {
        return new self(sessionId: $sessionId, message: $message);
    }
}
