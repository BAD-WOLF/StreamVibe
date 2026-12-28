<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\EmailVerification\Verify\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do VerifyEmailUseCase: o `data` de POST /verify/email.
 *
 *     {"already_verified": false}
 *
 * O email está confirmado (link inválido ou senha errada saem como erro);
 * `already_verified` diz se já estava antes deste pedido.
 *
 * NOTA (out/2026): o EmailVerificationController montava esse JSON na mão
 * (com um "TODO: Create EmailVerificationResponse DTO"); agora é o DTO do
 * UseCase.
 *
 * NOTA (dez/2026): saíram o user_id (é o do link, que o cliente já tem) e o
 * verified (era sempre true).
 */
final class VerifyEmailResponse
{
    /**
     * @param bool        $alreadyVerified
     * @param string|null $message
     */
    public function __construct(
        #[SerializedName('already_verified')]
        public private(set) bool $alreadyVerified {
            /**
             * @return bool
             */ get => $this->alreadyVerified;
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
     * @param bool        $alreadyVerified
     * @param string|null $message
     *
     * @return self
     */
    public static function success(bool $alreadyVerified, ?string $message = null): self
    {
        return new self(alreadyVerified: $alreadyVerified, message: $message);
    }
}
