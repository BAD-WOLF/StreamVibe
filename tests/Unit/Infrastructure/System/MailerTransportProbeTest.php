<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\System;

use App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus;
use App\Infrastructure\System\MailerTransportProbe;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport;

/**
 * MailerTransportProbe com um servidor SMTP de mentira (outro processo do
 * PHP, numa porta livre do localhost): no ar, com o login recusado e fora
 * do ar; e os casos em que não há servidor para conferir.
 *
 * NOTA (dez/2026): criado na revisão da fase 3.
 */
final class MailerTransportProbeTest extends TestCase
{
    /**
     * Atende uma conversa SMTP: 220, EHLO, AUTH (aceito só com "certa") e
     * QUIT. A primeira linha que ele escreve é a porta.
     */
    private const string SERVER = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0');
        echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";
        $client = stream_socket_accept($server, 10);
        fwrite($client, "220 fake ESMTP\r\n");
        while (($line = fgets($client)) !== false) {
            fwrite($client, match (true) {
                str_starts_with($line, 'EHLO') => "250-fake\r\n250 AUTH PLAIN\r\n",
                str_starts_with($line, 'AUTH PLAIN') => str_contains(base64_decode(substr(trim($line), 11)), 'certa') ? "235 ok\r\n" : "535 wrong\r\n",
                str_starts_with($line, 'QUIT') => "221 bye\r\n",
                default => "250 ok\r\n",
            });
        }
        PHP;

    /**
     * @var resource|null
     */
    private $server;

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
    }

    public function testAServerThatAnswers(): void
    {
        $port = $this->startServer();

        $status = $this->probe("smtp://127.0.0.1:{$port}");

        self::assertSame(["smtp://127.0.0.1:{$port}", true, null], [$status->transport, $status->reachable, $status->error]);
        self::assertIsFloat($status->latencyMs);
        self::assertGreaterThan(0.0, $status->latencyMs);
    }

    public function testTheUserAndThePasswordAreCheckedAndNeverShown(): void
    {
        $port = $this->startServer();

        $status = $this->probe("smtp://app:certa@127.0.0.1:{$port}");

        self::assertSame(["smtp://127.0.0.1:{$port}", true, null], [$status->transport, $status->reachable, $status->error]);
    }

    public function testAWrongPassword(): void
    {
        $port = $this->startServer();

        $status = $this->probe("smtp://app:errada@127.0.0.1:{$port}");

        self::assertSame(["smtp://127.0.0.1:{$port}", false, null], [$status->transport, $status->reachable, $status->latencyMs]);
        self::assertStringContainsString('Failed to authenticate', (string) $status->error);
        self::assertStringNotContainsString('errada', (string) $status->error);
    }

    public function testAServerThatIsDown(): void
    {
        // uma porta que acabou de ser solta: ninguém responde nela
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($free);
        $port = substr((string) strrchr((string) stream_socket_get_name($free, false), ':'), 1);
        fclose($free);

        $status = $this->probe("smtp://127.0.0.1:{$port}");

        self::assertSame(["smtp://127.0.0.1:{$port}", false, null], [$status->transport, $status->reachable, $status->latencyMs]);
        self::assertNotSame('', (string) $status->error);
    }

    public function testAnotherAddressCanBeCheckedBeforeItCounts(): void
    {
        $port = $this->startServer();
        $probe = new MailerTransportProbe(new Transport([...Transport::getDefaultFactories()]), 'null://null');

        $status = $probe->probe("smtp://127.0.0.1:{$port}");

        self::assertSame(["smtp://127.0.0.1:{$port}", true], [$status->transport, $status->reachable]);
        self::assertSame('null://', $probe->probe()->transport);
    }

    public function testATransportWithoutAServerCannotBeChecked(): void
    {
        $status = $this->probe('null://null');

        self::assertSame(['null://', null, null, null], [$status->transport, $status->reachable, $status->latencyMs, $status->error]);
    }

    public function testAnAddressTheMailerDoesNotUnderstand(): void
    {
        foreach (['not a dsn', 'foo://mail.example.com:25'] as $dsn) {
            $status = $this->probe($dsn);

            self::assertSame([null, false, null], [$status->transport, $status->reachable, $status->latencyMs]);
            self::assertNotSame('', (string) $status->error);
        }
    }

    private function probe(string $dsn): MailServerStatus
    {
        return new MailerTransportProbe(new Transport([...Transport::getDefaultFactories()]), $dsn)->probe();
    }

    /**
     * @return int a porta
     */
    private function startServer(): int
    {
        $server = proc_open([PHP_BINARY, '-n', '-r', self::SERVER], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($server);
        $this->server = $server;

        $port = (int) fgets($pipes[1]);
        self::assertGreaterThan(0, $port);

        return $port;
    }
}
