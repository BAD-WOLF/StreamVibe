<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class UserNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'User not found',
        int $code = 404,
        ?\Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    public function getErrorType(): string
    {
        return 'user_not_found_error';
    }

    public static function withId(int $userId): self
    {
        return new self(context: ['user_id' => $userId])
            ->withMessage('User with ID {id} not found', ['{id}' => $userId]);
    }
}
