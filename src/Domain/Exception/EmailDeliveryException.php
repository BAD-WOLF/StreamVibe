<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class EmailDeliveryException extends DomainException
{
    /**
     * @param string          $message
     * @param int             $code
     * @param \Exception|null $previous
     * @param array           $context
     */
    public function __construct(
        string $message,
        int $code = 503,
        ?\Exception $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous, $context);
    }

    /**
     * @return string
     */
    public function getErrorType(): string
    {
        return 'email_delivery_error';
    }
}
