<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

final class ResetTokenNotFoundException extends DomainException
{
    /**
     * @param string               $message
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        int $code = 404,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    #[\Override]
    public function getErrorType(): string
    {
        return 'reset_token_not_found_error';
    }

    /**
     * @param string $token
     *
     * @return self
     */
    public static function byToken(string $token): self
    {
        return new self(
            'No reset request found for provided token',
            404,
            null,
            [
                'token' => substr($token, 0, 8) . '***',
                'token_length' => strlen($token),
            ]
        );
    }
}
