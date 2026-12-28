<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class UserAlreadyExistsException extends DomainException
{
    public function __construct(
        string $message,
        int $code = 409,
        ?\Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    public function getErrorType(): string
    {
        return 'user_already_exists_error';
    }
}
