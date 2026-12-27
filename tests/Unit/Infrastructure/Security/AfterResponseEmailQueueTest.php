<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus;
use App\Application\System\Port\MailServerProbeInterface;
use App\Domain\Exception\EmailDeliveryException;
use App\Infrastructure\Security\AfterResponseEmailQueue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * AfterResponseEmailQueue: as tarefas esperam o fim da requisição e rodam no
 * idioma dela.
 *
 * NOTA (dez/2026): criado na revisão de segurança da fase 6.
 */
final class AfterResponseEmailQueueTest extends TestCase
{
    public function testTheTasksRunOnceAfterTheResponseInTheLanguageOfTheRequest(): void
    {
        $locale = new LocaleSwitcher('en', []);
        $queue = $this->queue(true, $locale);
        $ran = [];

        $locale->setLocale('pt_BR');
        $queue->sendAfterResponse(static function () use (&$ran, $locale): void {
            $ran[] = $locale->getLocale();
        });
        $locale->reset(); // o fim da requisição

        self::assertSame([], $ran);

        $queue->onTerminate();
        $queue->onTerminate();

        self::assertSame(['pt_BR'], $ran);
        self::assertSame('en', $locale->getLocale());
    }

    /**
     * Quem manda o email já registrou a falha; a resposta já saiu.
     */
    public function testAnEmailThatFailsDoesNotStopTheNextOne(): void
    {
        $queue = $this->queue(true);
        $ran = false;
        $queue->sendAfterResponse(static fn () => throw new EmailDeliveryException('Failed to send an account email'));
        $queue->sendAfterResponse(static function () use (&$ran): void {
            $ran = true;
        });

        $queue->onTerminate();

        self::assertTrue($ran);
    }

    /**
     * @return iterable<string, array{bool|null}>
     */
    public static function serverThatAnswersProvider(): iterable
    {
        yield 'answers' => [true];
        yield 'cannot be known without sending' => [null];
    }

    #[DataProvider('serverThatAnswersProvider')]
    public function testAServerThatAnswersIsAccepted(?bool $reachable): void
    {
        $this->expectNotToPerformAssertions();

        $this->queue($reachable)->ensureAvailable();
    }

    public function testAServerThatDoesNotAnswerIsA503ForEveryone(): void
    {
        $this->expectException(EmailDeliveryException::class);
        $this->expectExceptionCode(503);

        $this->queue(false)->ensureAvailable();
    }

    private function queue(?bool $reachable, ?LocaleSwitcher $locale = null): AfterResponseEmailQueue
    {
        $mailServer = $this->createStub(MailServerProbeInterface::class);
        $mailServer->method('probe')->willReturn(new MailServerStatus(
            transport: 'smtp://mail.example.com',
            reachable: $reachable,
            latencyMs: null,
            error: $reachable === false ? 'Connection refused' : null,
        ));

        return new AfterResponseEmailQueue($mailServer, $locale ?? new LocaleSwitcher('en', []), new NullLogger());
    }
}
