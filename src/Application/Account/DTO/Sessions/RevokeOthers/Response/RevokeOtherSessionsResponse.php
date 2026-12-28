<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\RevokeOthers\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do RevokeOtherSessionsUseCase (DELETE /me/sessions):
 *
 *     {"revoked_sessions": 2}
 *
 * revoked_sessions: quantas ainda valiam; a de quem pediu continua aberta.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class RevokeOtherSessionsResponse
{
    /**
     * @param int         $revokedSessions
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('revoked_sessions')]
        public private(set) int $revokedSessions {
            /**
             * @return int
             */ get => $this->revokedSessions;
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
     * @param int         $revokedSessions
     * @param string|null $message
     *
     * @return self
     */
    public static function success(int $revokedSessions, ?string $message = null): self
    {
        return new self(revokedSessions: $revokedSessions, message: $message);
    }
}
