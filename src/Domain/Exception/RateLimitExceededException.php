<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class RateLimitExceededException extends DomainException
{
    public function __construct(
        string $message,
        int $code = 429,
        ?\Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    public function getErrorType(): string
    {
        return 'rate_limit_exceeded_error';
    }
}
