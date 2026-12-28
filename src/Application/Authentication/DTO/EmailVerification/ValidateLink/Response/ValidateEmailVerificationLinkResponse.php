<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\EmailVerification\ValidateLink\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do ValidateEmailVerificationLinkUseCase: o `data` de
 * GET /verify/email/validate.
 *
 *     {"valid": true, "already_verified": false, "email": "ana@example.com"}
 *
 * Link inválido ou expirado NÃO é erro aqui: volta 200 com valid=false
 * (é uma consulta). Só parâmetros inválidos (400) saem como erro.
 *
 * O `email` é o da conta do link, para a página mostrar de quem é a senha
 * que ela pede; só vem com um link que vale (quem o tem abriu a caixa de
 * entrada dele).
 *
 * NOTA (out/2026): o controller montava esse JSON na mão, com a
 * `message` repetida dentro de `data`; agora `message` fica só no
 * envelope.
 *
 * NOTA (dez/2026): entrou o email e saiu o user_id (é o do link, que o
 * cliente já tem).
 */
final class ValidateEmailVerificationLinkResponse
{
    /**
     * @param bool        $valid
     * @param bool        $alreadyVerified
     * @param string|null $email
     * @param string|null $message
     */
    public function __construct(
        public private(set) bool $valid {
            /**
             * @return bool
             */ get => $this->valid;
        },
        #[SerializedName('already_verified')]
        public private(set) bool $alreadyVerified {
            /**
             * @return bool
             */ get => $this->alreadyVerified;
        },
        public private(set) ?string $email {
            /**
             * @return string|null
             */ get => $this->email;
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
     * O link vale (ou venceu, e a conta dele já está pronta).
     *
     * @param string      $email
     * @param bool        $alreadyVerified
     * @param string|null $message
     *
     * @return self
     */
    public static function accepted(string $email, bool $alreadyVerified, ?string $message = null): self
    {
        return new self(valid: true, alreadyVerified: $alreadyVerified, email: $email, message: $message);
    }

    /**
     * O link não vale; nada mais é dito sobre a conta.
     *
     * @param string|null $message
     *
     * @return self
     */
    public static function refused(?string $message = null): self
    {
        return new self(valid: false, alreadyVerified: false, email: null, message: $message);
    }
}
