<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\Register\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do RegisterUserUseCase: o `data` de POST /register.
 *
 *     {"expires_in": 3600}
 *
 * expires_in: por quantos segundos o link do email funciona. É a mesma
 * resposta para qualquer email, com ou sem conta.
 *
 * NOTA (out/2026):
 * - Movido de DTO/Register/ para DTO/Register/Response/.
 * - `message` é envelope: o RegisterUserOutput a expõe no nível de cima.
 *
 * NOTA (dez/2026): saiu o user_id. Ele só existia quando a conta existia, e
 * com ele qualquer pessoa consultava a situação dela.
 */
final class RegisterUserResponse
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
