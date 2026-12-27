<?php

declare(strict_types = 1);

namespace App\Domain\Exception;

use Exception;

/**
 *
 */
class BusinessLogicException extends DomainException {
    /**
     * @param string          $message
     * @param int             $code
     * @param \Exception|null $previous
     * @param array           $context
     */
    public function __construct(
        string $message,
        int $code = 422,
        ?Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    /**
     * @return string
     */
    public function getErrorType(): string {
        return 'business_logic_error';
    }

    /**
     * @param string     $resource
     * @param mixed|null $identifier
     *
     * @return self
     */
    public static function notFound(string $resource, mixed $identifier = null): self {
        $message = $identifier
            ? sprintf('%s with identifier "%s" not found', $resource, $identifier)
            : sprintf('%s not found', $resource);

        return new self($message, 404, null, [
            'resource' => $resource,
            'identifier' => $identifier,
        ]);
    }

    /**
     * @param string $operation
     * @param string $reason
     *
     * @return self
     */
    public static function invalidOperation(string $operation, string $reason = ''): self {
        $message = sprintf('Invalid operation: %s', $operation);
        if ($reason) {
            $message .= sprintf(' (%s)', $reason);
        }

        return new self($message, 422, null, [
            'operation' => $operation,
            'reason' => $reason,
        ]);
    }

    /**
     * @param string $service
     * @param string $reason
     *
     * @return self
     */
    public static function serviceUnavailable(string $service, string $reason = ''): self {
        $message = sprintf('Service "%s" is temporarily unavailable', $service);
        if ($reason) {
            $message .= sprintf(': %s', $reason);
        }

        return new self($message, 503, null, [
            'service' => $service,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array
     */
    public function toArray(): array {
        return [
            'type' => $this->getErrorType(),
            'message' => $this->getMessage(),
            'code' => $this->getCode(),
            'context' => $this->context,
        ];
    }

    /**
     * NOTA (nov/2026): administração de contas — a ação tiraria o último
     * owner (papel, bloqueio ou exclusão).
     *
     * @return self
     */
    public static function lastOwner(): self {
        return new self(
            'The last owner cannot lose the owner role, be blocked or be deleted',
            409,
            null,
            ['rule' => 'last_owner'],
        );
    }

    /**
     * NOTA (nov/2026): administração de contas — a conta já está no estado
     * pedido (já confirmada, já bloqueada, não bloqueada, já tem o papel).
     * 409: a ação não muda nada, e não entra no log de auditoria.
     *
     * @param string $reason
     *
     * @return self
     */
    public static function vaultLocked(string $reason): self {
        return new self($reason, 409, null, ['rule' => 'vault_locked']);
    }
    public static function noChange(string $reason): self {
        return new self($reason, 409, null, ['rule' => 'no_change']);
    }

    /**
     * NOTA (dez/2026): par de chaves do JWT — o disco do servidor não deixa
     * gravar (em produção, no Platform.sh, ele é só leitura).
     *
     * @param string $reason
     *
     * @return self
     */
    public static function readOnlyServer(string $reason): self {
        return new self($reason, 409, null, ['rule' => 'read_only_server']);
    }

    /**
     * NOTA (dez/2026): confirmação da senha — erros demais.
     *
     * @param string $reason
     * @param int    $retryAfter segundos (vai também no header Retry-After)
     *
     * @return self
     */
    public static function tooManyAttempts(string $reason, int $retryAfter): self {
        return new self($reason, 429, null, ['rule' => 'too_many_attempts', 'retry_after' => $retryAfter]);
    }
}
