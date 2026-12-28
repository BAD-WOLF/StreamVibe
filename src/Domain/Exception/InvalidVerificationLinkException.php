<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

/**
 * Link de verificação de email inválido, adulterado ou vencido.
 *
 * NOTA (out/2026): antes o EmailVerificationController capturava a
 * VerifyEmailExceptionInterface do bundle e montava o JSON de erro na mão
 * (formato diferente do resto da API). Agora o adaptador
 * (Infrastructure\Security\EmailVerifier) traduz a exceção do bundle para
 * esta, e o ExceptionListener responde 400 no formato padrão
 * (success/error{type,message}).
 */
final class InvalidVerificationLinkException extends DomainException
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

    /**
     * @return string
     */
    #[\Override]
    public function getErrorType(): string
    {
        return 'invalid_verification_link_error';
    }

    /**
     * @param string          $reason   motivo devolvido pelo VerifyEmailBundle
     * @param int             $userId
     * @param \Throwable|null $previous
     * @param bool            $expired  o link é autêntico, só passou da validade
     *
     * @return self
     */
    public static function fromReason(
        string $reason,
        int $userId,
        ?Throwable $previous = null,
        bool $expired = false,
    ): self {
        return new self(
            $reason,
            400,
            $previous,
            ['user_id' => $userId, 'expired' => $expired],
        );
    }

    /**
     * NOTA (dez/2026): o número da conta no link não é de ninguém. A resposta
     * é a de um link adulterado: que a conta não existe só interessa a quem
     * está testando números.
     *
     * @param int $userId
     *
     * @return self
     */
    public static function unknownAccount(int $userId): self
    {
        return self::fromReason('The link to verify your email is invalid. Please request a new link.', $userId);
    }

    /**
     * NOTA (dez/2026): o link é nosso (a assinatura confere) e passou da
     * validade?
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        return ($this->getContext()['expired'] ?? false) === true;
    }
}
