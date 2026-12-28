<?php

declare(strict_types = 1);

namespace App\Domain\Exception;

use Throwable;

/**
 *
 */
class ValidationException extends DomainException {
    /** @var list<string> */
    public array $errors = [] {
        get {
            return $this->errors;
        }
    }

    /**
     * @param string               $message
     * @param list<string>         $errors
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message = 'Validation failed',
        array $errors = [],
        int $code = 400,
        ?Throwable $previous = null,
        array $context = [],
    ) {
        parent::__construct($message, $code, $previous, $context);
        $this->errors = $errors;
    }

    /**
     * @return bool
     */
    public function hasErrors(): bool {
        return $this->errors !== [];
    }

    /**
     * Getter explícito para $errors.
     *
     * Necessário porque o ExceptionListener da aplicação chama
     * $exception->getErrors() genericamente para qualquer exceção de
     * validação. A propriedade $errors já é pública (com property hook),
     * mas sem este method algumas subclasses (ex.: UserValidationException
     * em App\Domain\Exception) quebravam com
     * "Call to undefined method ...::getErrors()".
     *
     * @return list<string>
     */
    public function getErrors(): array {
        return $this->errors;
    }

    /**
     * @return string
     */
    public function getErrorType(): string {
        return 'validation_error';
    }
}