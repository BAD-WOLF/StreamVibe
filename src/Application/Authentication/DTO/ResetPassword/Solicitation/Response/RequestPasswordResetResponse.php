<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\ResetPassword\Solicitation\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do RequestPasswordResetUseCase: o `data` de
 * POST /reset-password.
 *
 *     {"expires_in": 3600}
 *
 * expires_in: por quantos segundos o link do email funciona. É a mesma
 * resposta para qualquer email, com ou sem conta.
 *
 * NOTA (out/2026): era o DTO/Reset/Response/ResetPasswordResponse, usado
 * também pelo cancelamento. Saíram request_id e user_id — davam o id
 * interno da conta para quem só sabe o email.
 *
 * NOTA (dez/2026): saíram email_sent e expires_at. Os dois mudavam quando o
 * email tinha conta.
 */
final class RequestPasswordResetResponse
{
    /**
     * @param int         $expiresIn
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('expires_in')]
        public private(set) int $expiresIn {
            /**
             * @return int
             */ get => $this->expiresIn;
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
     * @param int         $expiresIn
     * @param string|null $message
     *
     * @return self
     */
    public static function success(int $expiresIn, ?string $message = null): self
    {
        return new self(expiresIn: $expiresIn, message: $message);
    }
}
