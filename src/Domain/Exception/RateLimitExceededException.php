<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

final class RateLimitExceededException extends DomainException
{
    /**
     * @param string               $message
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        int $code = 429,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    #[\Override]
    public function getErrorType(): string
    {
        return 'rate_limit_exceeded_error';
    }
}
