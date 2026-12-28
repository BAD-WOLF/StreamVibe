<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\ResendVerification\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do ResendVerificationEmailUseCase: o `data` de
 * POST /resend-verification.
 *
 *     {"expires_in": 3600}
 *
 * O mesmo formato do cadastro (RegisterUserResponse) e do pedido de troca
 * de senha (RequestPasswordResetResponse): por quantos segundos o link do
 * email funciona. É a mesma resposta para qualquer email, com ou sem conta.
 *
 * NOTA (out/2026): é a resposta do UseCase próprio de reenvio.
 *
 * NOTA (dez/2026): saiu o email_sent: era ele que dizia se o email tem conta.
 */
final class ResendVerificationEmailResponse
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
