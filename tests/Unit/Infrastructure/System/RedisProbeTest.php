<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\System;

use App\Application\System\DTO\Dependencies\Response\Model\CacheServerStatus;
use App\Infrastructure\ExternalServices\TmdbAnswerCache;
use App\Infrastructure\System\RedisProbe;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;

/**
 * RedisProbe com um Redis de mentira (outro processo do PHP, numa porta livre
 * do localhost): no ar, com a senha recusada e fora do ar; e os casos em que
 * ninguém procura o Redis.
 *
 * NOTA (dez/2026): criado com o Redis.
 */
final class RedisProbeTest extends TestCase
{
    /**
     * Atende uma conversa com o Redis: cada pedido vem como "*<palavras>" e, para
     * cada palavra, "$<tamanho>" e ela. AUTH só aceita "certa". A primeira linha
     * que ele escreve é a porta; o argumento é o maxmemory.
     */
    private const string SERVER = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0');
        echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";
        $client = stream_socket_accept($server, 10);
        $info = "# Server\r\nredis_version:8.2.1\r\n# Memory\r\nused_memory:1310720\r\nmaxmemory:{$argv[1]}\r\n# Stats\r\nkeyspace_hits:380\r\nkeyspace_misses:42\r\n";
        while (($line = fgets($client)) !== false) {
            $words = [];
            for ($left = (int) substr($line, 1); $left > 0; --$left) {
                $words[] = substr(stream_get_contents($client, (int) substr(fgets($client), 1) + 2), 0, -2);
            }
            fwrite($client, match (strtoupper($words[0])) {
                'AUTH' => $words[1] === 'certa' ? "+OK\r\n" : "-WRONGPASS invalid username-password pair\r\n",
                'DBSIZE' => ":42\r\n",
                'INFO' => sprintf("$%d\r\n%s\r\n", strlen($info), $info),
                default => "+OK\r\n",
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

    public function testARedisThatAnswers(): void
    {
        $status = $this->probe("redis://127.0.0.1:{$this->startServer()}");

        self::assertSame([true, null, '8.2.1'], [$status->reachable, $status->error, $status->version]);
        self::assertSame([1_310_720, 134_217_728], [$status->usedBytes, $status->maxBytes]);
        self::assertSame([42, 380, 42, 300], [$status->answers, $status->hits, $status->misses, $status->seconds]);
        self::assertGreaterThan(0.0, $status->latencyMs);
    }

    /**
     * Sem limite de memória, o Redis diz 0.
     */
    public function testARedisWithoutALimit(): void
    {
        $status = $this->probe("redis://127.0.0.1:{$this->startServer(maxMemory: 0)}");

        self::assertSame([true, 1_310_720, null], [$status->reachable, $status->usedBytes, $status->maxBytes]);
    }

    public function testThePasswordIsCheckedAndNeverShown(): void
    {
        self::assertTrue($this->probe("redis://:certa@127.0.0.1:{$this->startServer()}")->reachable);
        $this->tearDown();

        $status = $this->probe("redis://:errada@127.0.0.1:{$this->startServer()}");

        self::assertFalse($status->reachable);
        self::assertStringContainsString('WRONGPASS', (string) $status->error);
        self::assertStringNotContainsString('errada', (string) $status->error);
    }

    public function testARedisThatIsDown(): void
    {
        $status = $this->probe("redis://{$this->freeAddress()}");

        self::assertStringContainsString('Connection refused', (string) $status->error);
        $this->assertWithoutNumbers(false, 300, $status);
    }

    public function testAnAddressThatIsNotOfARedis(): void
    {
        $status = $this->probe('localhost:6379');

        self::assertStringContainsString('Invalid Redis DSN', (string) $status->error);
        $this->assertWithoutNumbers(false, 300, $status);
    }

    /**
     * Ninguém responde neste endereço, e mesmo assim não há erro: com 0 segundos
     * nem a API nem o painel procuram o Redis.
     */
    public function testTurnedOffItIsNotLookedFor(): void
    {
        $status = $this->probe("redis://{$this->freeAddress()}", seconds: '0');

        self::assertNull($status->error);
        $this->assertWithoutNumbers(null, 0, $status);
    }

    public function testMoreThanOneServerHasNoSingleNumber(): void
    {
        $status = $this->probe("redis:?host[{$this->freeAddress()}]&host[{$this->freeAddress()}]");

        self::assertNull($status->error);
        $this->assertWithoutNumbers(null, 300, $status);
    }

    private function assertWithoutNumbers(?bool $reachable, int $seconds, CacheServerStatus $status): void
    {
        self::assertSame([$reachable, $seconds], [$status->reachable, $status->seconds]);
        self::assertSame(
            [null, null, null, null, null, null, null],
            [$status->latencyMs, $status->version, $status->usedBytes, $status->maxBytes, $status->answers, $status->hits, $status->misses],
        );
    }

    private function probe(string $url, string $seconds = '300'): CacheServerStatus
    {
        $answers = new TmdbAnswerCache(static fn(): CacheItemPoolInterface => self::fail('Only the numbers are read'), new NullLogger(), $seconds);

        return new RedisProbe($url, $answers)->probe();
    }

    /**
     * Uma porta que acabou de ser solta: ninguém responde nela.
     */
    private function freeAddress(): string
    {
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($free);
        $address = (string) stream_socket_get_name($free, false);
        fclose($free);

        return $address;
    }

    /**
     * @return int a porta
     */
    private function startServer(int $maxMemory = 134_217_728): int
    {
        $server = proc_open([PHP_BINARY, '-n', '-r', self::SERVER, (string) $maxMemory], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($server);
        $this->server = $server;

        $port = (int) fgets($pipes[1]);
        self::assertGreaterThan(0, $port);

        return $port;
    }
}
