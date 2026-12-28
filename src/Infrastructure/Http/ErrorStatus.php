<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\EmailDeliveryException;
use App\Domain\Exception\ExternalServiceException;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\Exception\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Throwable;

/**
 * O status HTTP de cada erro. De 500 para cima o problema é do servidor; os
 * outros são de quem pediu.
 *
 * NOTA (dez/2026): saiu do ExceptionListener, para o SentryEventFilter saber
 * quais erros são do servidor.
 */
final class ErrorStatus
{
    /**
     * @param \Throwable $exception
     *
     * @return int
     */
    public static function of(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof DomainException => self::ofDomain($exception),
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            // o firewall responde por eles
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AccessDeniedException => 403,
            default => 500,
        };
    }

    /**
     * De uma exceção de domínio: o código dela, ou o padrão do tipo se o
     * código não for um status HTTP de erro (4xx/5xx).
     *
     * @param \App\Domain\Exception\DomainException $exception
     *
     * @return int
     */
    private static function ofDomain(DomainException $exception): int
    {
        $code = $exception->getCode();

        if ($code >= 400 && $code <= 599) {
            return $code;
        }

        return match (true) {
            $exception instanceof ValidationException => 400,
            $exception instanceof BusinessLogicException => 422,
            $exception instanceof RateLimitExceededException => 429,
            $exception instanceof ExternalServiceException => 502,
            $exception instanceof EmailDeliveryException => 503,
            default => 500,
        };
    }
}
