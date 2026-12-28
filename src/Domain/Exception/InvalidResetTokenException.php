<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class InvalidResetTokenException extends DomainException
{
    public function __construct(
            string $message,
            int $code = 400,
            ?\Exception $previous = null,
            array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    public function getErrorType(): string
    {
        return 'invalid_reset_token_error';
    }

    /**
     * Token recusado pelo ResetPasswordBundle (mal formado, inexistente ou
     * que não confere), com a mensagem do próprio bundle — texto feito
     * para o usuário final ("The reset password link is invalid...").
     *
     * NOTA (out/2026): criado para o PasswordResetManager, espelhando
     * InvalidVerificationLinkException::fromReason(). O bundleError()
     * usado antes prefixava a mensagem com "Reset password bundle error:",
     * detalhe interno que chegava ao cliente.
     *
     * @param string          $reason
     * @param \Exception|null $previous
     *
     * @return self
     */
    public static function fromReason(string $reason, ?\Exception $previous = null): self
    {
        return new self($reason, 400, $previous);
    }
}