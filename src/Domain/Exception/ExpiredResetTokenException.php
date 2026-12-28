<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

final class ExpiredResetTokenException extends DomainException
{
    /**
     * @param string               $message
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message = 'The password reset token has expired',
        int $code = 410,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    #[\Override]
    public function getErrorType(): string
    {
        return 'expired_reset_token_error';
    }

    public static function tokenExpired(string $token, ?\DateTimeInterface $expiredAt = null): self
    {
        $context = ['token' => substr($token, 0, 8) . '***'];

        if ($expiredAt === null) {
            return new self(context: $context);
        }

        return new self(context: $context + ['expired_at' => $expiredAt->format('c')])->withMessage(
            'The password reset token has expired (expired at {date})',
            ['{date}' => $expiredAt->format('Y-m-d H:i:s')],
        );
    }

    /**
     * @param \DateTimeInterface $expiresAt
     *
     * @return self
     */
    public static function create(\DateTimeInterface $expiresAt): self
    {
        return new self(
            sprintf(
                'Token expired at %s (current time: %s)',
                $expiresAt->format('Y-m-d H:i:s'),
                (new \DateTime())->format('Y-m-d H:i:s')
            ),
            410,
            null,
            ['expired_at' => $expiresAt->format('c')]
        );
    }
}
