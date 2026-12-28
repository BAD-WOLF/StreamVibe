<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Http;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\EmailDeliveryException;
use App\Domain\Exception\ExternalServiceException;
use App\Domain\Exception\PermissionDeniedException;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\Exception\UserValidationException;
use App\Infrastructure\Http\ErrorStatus;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Throwable;

/**
 * ErrorStatus: o status de cada erro, pelo código dele ou pelo tipo.
 *
 * NOTA (dez/2026): criado com o SentryEventFilter.
 */
final class ErrorStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable, int}>
     */
    public static function errorProvider(): iterable
    {
        yield 'the code of a domain error' => [new PermissionDeniedException('no', 403), 403];
        yield 'a validation error without a status' => [new UserValidationException('invalid'), 400];
        yield 'a business error without a status' => [new BusinessLogicException('no'), 422];
        yield 'a limit without a status' => [new RateLimitExceededException('wait'), 429];
        yield 'an external service without a status' => [new ExternalServiceException('down'), 502];
        yield 'an email without a status' => [new EmailDeliveryException('down'), 503];
        yield 'an HTTP error of Symfony' => [new NotFoundHttpException(), 404];
        yield 'who is not logged in' => [new BadCredentialsException(), 401];
        yield 'who cannot do it' => [new AccessDeniedException(), 403];
        yield 'anything else is a problem of the server' => [new LogicException('bug'), 500];
    }

    #[DataProvider('errorProvider')]
    public function testEachErrorHasItsStatus(Throwable $exception, int $status): void
    {
        self::assertSame($status, ErrorStatus::of($exception));
    }
}
