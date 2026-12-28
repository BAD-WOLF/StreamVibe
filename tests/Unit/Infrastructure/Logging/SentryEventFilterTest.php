<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Logging;

use App\Domain\Exception\UserValidationException;
use App\Infrastructure\Logging\SentryEventFilter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * SentryEventFilter: só os erros do servidor saem daqui, e sem senha, código de
 * link ou email. A configuração do Sentry também entra: sem ela o corpo do
 * pedido iria junto.
 *
 * NOTA (dez/2026): criado na revisão de segurança.
 */
final class SentryEventFilterTest extends TestCase
{
    public function testAMistakeInTheRequestIsNotSent(): void
    {
        self::assertNull($this->filter(new UserValidationException('invalid')));
        self::assertNull($this->filter(new NotFoundHttpException('No route found')));
    }

    public function testAnErrorOfTheServerGoesWithoutTheSecrets(): void
    {
        $exception = new RuntimeException('Cannot save ana@example.com with token=abc123');
        $bag = new ExceptionDataBag($exception, new Stacktrace([new Frame('save', 'src/X.php', 7, vars: ['password' => 'hunter22'])]));
        $event = Event::createEvent()->setExceptions([$bag])->setRequest([
            'url' => 'https://site.test/pt_BR/api/reset-password/status/a1B2c3D4',
            'method' => 'GET',
            'query_string' => 'signature=abc&page=2',
            'headers' => ['referer' => ['https://site.test/pt_BR/auth/repassword/a1B2c3D4']],
        ]);

        $sent = $this->filter($exception, $event);

        self::assertNotNull($sent);
        self::assertSame('Cannot save *** with token=***', $sent->getExceptions()[0]->getValue());
        self::assertSame([], $sent->getExceptions()[0]->getStacktrace()?->getFrame(0)->getVars());
        self::assertSame([
            'url' => 'https://site.test/pt_BR/api/reset-password/status/***',
            'method' => 'GET',
            'query_string' => 'signature=***&page=2',
            'headers' => ['referer' => ['https://site.test/pt_BR/auth/repassword/***']],
        ], $sent->getRequest());
    }

    public function testTheBodyOfTheRequestIsNeverSent(): void
    {
        $config = Yaml::parseFile(dirname(__DIR__, 4).'/config/packages/sentry.yaml');

        foreach (['when@prod', 'when@dev'] as $environment) {
            $options = $config[$environment]['sentry']['options'];
            self::assertSame('none', $options['max_request_body_size'], $environment);
            self::assertSame(SentryEventFilter::class, $options['before_send'], $environment);
        }
    }

    private function filter(Throwable $exception, ?Event $event = null): ?Event
    {
        return new SentryEventFilter()($event ?? Event::createEvent(), EventHint::fromArray(['exception' => $exception]));
    }
}
