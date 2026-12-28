<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\Sessions\List\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do ListOwnSessionsUseCase: o `data` de GET /me/sessions.
 *
 *     {"current": 9, "sessions": [{"id": 9, "created_at": "...", "last_used_at": "...", "expires_at": "...",
 *      "ip": "203.0.113.10", "user_agent": "..."}]}
 *
 * - current: o id da sessão de quem está pedindo (null para um JWT sem sessão);
 * - sessions: cada navegador em que a conta está aberta, como no detalhe da conta
 *   que o admin vê, do usado há menos tempo para o mais antigo.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
final class ListOwnSessionsResponse
{
    /**
     * @param int|null                                                                       $current
     * @param list<\App\Application\Authentication\DTO\Shared\Response\Model\SessionSummary> $sessions
     * @param string|null                                                                    $message
     */
    public function __construct(
        public private(set) ?int $current {
            /**
             * @return int|null
             */ get => $this->current;
        },
        /**
         * @var list<\App\Application\Authentication\DTO\Shared\Response\Model\SessionSummary>
         */
        public private(set) array $sessions {
            /**
             * @return list<\App\Application\Authentication\DTO\Shared\Response\Model\SessionSummary>
             */ get => $this->sessions;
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
     * @param int|null                                                                       $current
     * @param list<\App\Application\Authentication\DTO\Shared\Response\Model\SessionSummary> $sessions
     * @param string|null                                                                    $message
     *
     * @return self
     */
    public static function success(?int $current, array $sessions, ?string $message = null): self
    {
        return new self(current: $current, sessions: $sessions, message: $message);
    }
}
