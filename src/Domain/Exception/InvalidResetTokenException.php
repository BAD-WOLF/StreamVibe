<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

final class InvalidResetTokenException extends DomainException
{
    /**
     * @param string               $message
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
            string $message,
            int $code = 400,
            ?Throwable $previous = null,
            array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    #[\Override]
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
     * @param \Throwable|null $previous
     *
     * @return self
     */
    public static function fromReason(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 400, $previous);
    }
}
