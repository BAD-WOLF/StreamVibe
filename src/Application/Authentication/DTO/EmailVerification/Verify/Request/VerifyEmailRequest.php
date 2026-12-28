<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\EmailVerification\Verify\Request;

use App\Application\Shared\Validation\RecordId;
use SensitiveParameter;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do VerifyEmailUseCase: o link de verificação que o usuário
 * abriu (POST /verify/email?expires=&id=&signature=&token=) e a senha dele.
 * Corpo: {"password": "..."}
 *
 * - userId: o `id` da query, para achar o usuário;
 * - signedUrl: a URL completa, para conferir a assinatura;
 * - ip: de onde vem o pedido, para limitar as tentativas de senha;
 * - password: a senha do cadastro.
 *
 * NOTA (out/2026): criado quando a verificação saiu do
 * EmailVerificationController (que buscava o usuário, validava o link e
 * salvava, tudo no controller) para o VerifyEmailUseCase. O Application
 * recebe a URL como string, não o Request do HttpFoundation.
 *
 * NOTA (dez/2026): entraram a senha e o IP.
 */
final class VerifyEmailRequest
{
    /**
     * @param int    $userId
     * @param string $signedUrl
     * @param string $ip
     * @param string $password
     */
    public function __construct(
        #[Ignore]
        #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
        public private(set) int $userId {
            /**
             * @return int
             */ get => $this->userId;
        },
        #[Ignore]
        #[Assert\NotBlank(message: 'Verification link cannot be blank')]
        public private(set) string $signedUrl {
            /**
             * @return string
             */ get => $this->signedUrl;
        },
        #[Ignore]
        public private(set) string $ip {
            /**
             * @return string
             */ get => $this->ip;
        },
        #[SensitiveParameter]
        #[Assert\NotBlank(message: 'Password cannot be blank')]
        #[Assert\Length(max: 4096)]
        public private(set) string $password {
            /**
             * @return string
             */ get => $this->password;
        },
    ) {
    }
}
