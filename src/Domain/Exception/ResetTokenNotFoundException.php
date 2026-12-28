<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class ResetTokenNotFoundException extends DomainException
{
    public function __construct(
        string $message,
        int $code = 404,
        ?\Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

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
