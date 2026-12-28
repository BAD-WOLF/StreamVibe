<?php

declare(strict_types = 1);

namespace App\Domain\Exception;

use Throwable;

/**
 *
 */
class ValidationException extends DomainException
{
    /** @var list<string> */
    public array $errors = [] {
        get {
            return $this->errors;
        }
    }

    /** @var array<int|string, string> */
    private array $fieldErrors = [];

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
    public function hasErrors(): bool
    {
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
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Os mesmos erros com o campo de cada um; um erro sem campo tem um número
     * no lugar do nome.
     *
     * @return array<int|string, string>
     */
    public function getFieldErrors(): array
    {
        return $this->fieldErrors === [] ? $this->errors : $this->fieldErrors;
    }

    /**
     * NOTA (dez/2026): criado para quem responde (o ExceptionListener) saber o
     * campo de cada erro sem procurar no contexto, que é só para o log.
     *
     * @param array<int|string, string> $fieldErrors
     *
     * @return $this
     */
    public function withFieldErrors(array $fieldErrors): static
    {
        $this->fieldErrors = $fieldErrors;

        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getErrorType(): string
    {
        return 'validation_error';
    }
}
