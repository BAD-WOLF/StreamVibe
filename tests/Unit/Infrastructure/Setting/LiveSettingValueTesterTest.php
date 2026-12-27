<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Setting;

use App\Application\System\DTO\Dependencies\Response\Model\ExternalServiceStatus;
use App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus;
use App\Application\System\Port\MailServerProbeInterface;
use App\Application\System\Port\MovieDatabaseProbeInterface;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Infrastructure\Security\SecretMasker;
use App\Infrastructure\Setting\LiveSettingValueTester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * LiveSettingValueTester: o que as conferências do email e do TMDB dizem de
 * um valor novo, e o que elas não conseguem dizer (passa).
 *
 * NOTA (dez/2026): criado na revisão da fase 4.
 */
final class LiveSettingValueTesterTest extends TestCase
{
    public function testAnEmailServerThatRefusesTheValue(): void
    {
        $mailServer = $this->createMock(MailServerProbeInterface::class);
        $mailServer->expects(self::once())->method('probe')->with('smtp://app:hunter22@mail:25')->willReturn(
            new MailServerStatus(transport: 'smtp://mail:25', reachable: false, latencyMs: null, error: 'smtp://app:hunter22@mail:25 was refused'),
        );

        $violation = $this->tester($mailServer)->violation($this->setting('MAILER_DSN'), 'smtp://app:hunter22@mail:25');

        self::assertSame('The email server did not accept this address: {reason}', $violation?->message);
        // a senha digitada não volta no erro
        self::assertSame(['{reason}' => 'smtp://app:***@mail:25 was refused'], $violation->parameters);
    }

    /**
     * @return iterable<string, array{bool|null}>
     */
    public static function acceptedMailServerProvider(): iterable
    {
        yield 'it answers' => [true];
        yield 'it cannot be checked without sending' => [null];
    }

    #[DataProvider('acceptedMailServerProvider')]
    public function testAnEmailServerThatIsFine(?bool $reachable): void
    {
        $mailServer = $this->createStub(MailServerProbeInterface::class);
        $mailServer->method('probe')->willReturn(new MailServerStatus(transport: 'x://', reachable: $reachable, latencyMs: null, error: null));

        self::assertNull($this->tester($mailServer)->violation($this->setting('MAILER_DSN'), 'x://y'));
    }

    /**
     * @return iterable<string, array{int|null, bool}>
     */
    public static function tmdbProvider(): iterable
    {
        yield 'accepted' => [200, true];
        yield 'refused' => [401, false];
        yield 'forbidden' => [403, false];
        yield 'down: there is no way to know' => [null, true];
        yield 'in trouble: there is no way to know' => [503, true];
    }

    #[DataProvider('tmdbProvider')]
    public function testTheTmdbKey(?int $status, bool $accepted): void
    {
        $tmdb = $this->createMock(MovieDatabaseProbeInterface::class);
        $tmdb->expects(self::once())->method('probe')->with('the-new-key')->willReturn(
            new ExternalServiceStatus(reachable: $status !== null, latencyMs: null, statusCode: $status, error: null),
        );

        $violation = $this->tester(tmdb: $tmdb)->violation($this->setting('TMDB_TOKEN'), 'the-new-key');

        self::assertSame($accepted ? null : 'TMDB did not accept this key', $violation?->message);
    }

    public function testNothingIsTestedForTheOthersNorWhenItIsOff(): void
    {
        $mailServer = $this->createMock(MailServerProbeInterface::class);
        $mailServer->expects(self::never())->method('probe');

        self::assertNull($this->tester($mailServer)->violation($this->setting('LOG_LEVEL'), 'debug'));
        self::assertNull($this->tester($mailServer, enabled: false)->violation($this->setting('MAILER_DSN'), 'foo://bar'));
    }

    private function tester(?MailServerProbeInterface $mailServer = null, ?MovieDatabaseProbeInterface $tmdb = null, bool $enabled = true): LiveSettingValueTester
    {
        return new LiveSettingValueTester(
            $mailServer ?? $this->createStub(MailServerProbeInterface::class),
            $tmdb ?? $this->createStub(MovieDatabaseProbeInterface::class),
            new SecretMasker([]),
            $enabled,
        );
    }

    private function setting(string $name): SettingDefinition
    {
        $definition = new SettingCatalog()->find($name);
        self::assertNotNull($definition);

        return $definition;
    }
}
