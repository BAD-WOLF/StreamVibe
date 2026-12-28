<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\ExternalServices;

use App\Infrastructure\ExternalServices\TmdbAnswerCache;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Clock\MockClock;

/**
 * TmdbAnswerCache: o que fica guardado, por quanto tempo, e que a API continua
 * respondendo sem o Redis.
 *
 * NOTA (dez/2026): criado com o Redis.
 */
final class TmdbAnswerCacheTest extends TestCase
{
    /** Quantas vezes o TMDB foi perguntado. */
    private int $asked = 0;

    public function testTheSameQuestionIsAskedOnce(): void
    {
        $cache = $this->cache(new ArrayAdapter());

        self::assertSame(['id' => 1], $cache->remember('/movie/1?language=pt-BR', $this->tmdb(['id' => 1])));
        self::assertSame(['id' => 1], $cache->remember('/movie/1?language=pt-BR', $this->tmdb(['id' => 'changed'])));
        self::assertSame(1, $this->asked);
    }

    public function testEachQuestionHasItsAnswer(): void
    {
        $cache = $this->cache(new ArrayAdapter());

        self::assertSame(['title' => 'Clube da Luta'], $cache->remember('/movie/550?language=pt-BR', $this->tmdb(['title' => 'Clube da Luta'])));
        self::assertSame(['title' => 'Fight Club'], $cache->remember('/movie/550?language=en', $this->tmdb(['title' => 'Fight Club'])));
        self::assertSame(2, $this->asked);
    }

    /**
     * Uma lista vazia também é uma resposta.
     */
    public function testAnEmptyAnswerIsKept(): void
    {
        $cache = $this->cache(new ArrayAdapter());

        self::assertSame([], $cache->remember('/search/movie?query=zzz', $this->tmdb([])));
        self::assertSame([], $cache->remember('/search/movie?query=zzz', $this->tmdb([])));
        self::assertSame(1, $this->asked);
    }

    #[DataProvider('lifetimes')]
    public function testNothingStaysForever(string $seconds, int $lifetime): void
    {
        $clock = new MockClock();
        $cache = $this->cache(new ArrayAdapter(clock: $clock), $seconds);
        $cache->remember('/movie/popular', $this->tmdb(['page' => 1]));

        $clock->sleep($lifetime - 5);
        self::assertSame(['page' => 1], $cache->remember('/movie/popular', $this->tmdb(['page' => 'new'])));

        $clock->sleep(10);
        self::assertSame(['page' => 'new'], $cache->remember('/movie/popular', $this->tmdb(['page' => 'new'])));
        self::assertSame(2, $this->asked);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function lifetimes(): iterable
    {
        yield 'a minute' => ['60', 60];
        yield 'five minutes' => ['300', 300];
        yield 'never more than an hour, whatever the variable says' => ['999999999', TmdbAnswerCache::MAX_SECONDS];
    }

    /**
     * Quem baixa o tempo no painel não espera a hora antiga acabar.
     */
    public function testAnotherTimeCountsAtOnce(): void
    {
        $pool = new ArrayAdapter();
        $this->cache($pool, '3600')->remember('/movie/popular', $this->tmdb(['page' => 'old']));

        self::assertSame(['page' => 'new'], $this->cache($pool, '60')->remember('/movie/popular', $this->tmdb(['page' => 'new'])));
        self::assertSame(2, $this->asked);
    }

    #[DataProvider('valuesThatTurnItOff')]
    public function testTurnedOffItDoesNotEvenLookForRedis(string $seconds): void
    {
        $cache = new TmdbAnswerCache(static fn(): CacheItemPoolInterface => self::fail('Redis was looked for'), new NullLogger(), $seconds);

        self::assertSame(['page' => 1], $cache->remember('/movie/popular', $this->tmdb(['page' => 1])));
        self::assertSame(['page' => 1], $cache->remember('/movie/popular', $this->tmdb(['page' => 1])));
        self::assertSame(2, $this->asked);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valuesThatTurnItOff(): iterable
    {
        yield 'zero' => ['0'];
        yield 'empty' => [''];
        yield 'negative' => ['-1'];
        yield 'not a number' => ['five minutes'];
    }

    public function testAnErrorOfTmdbIsNotKept(): void
    {
        $cache = $this->cache(new ArrayAdapter());

        try {
            $cache->remember('/movie/1', static fn(): array => throw new RuntimeException('TMDB is down'));
            self::fail('The error did not come out');
        } catch (RuntimeException $exception) {
            self::assertSame('TMDB is down', $exception->getMessage());
        }

        self::assertSame(['id' => 1], $cache->remember('/movie/1', $this->tmdb(['id' => 1])));
    }

    /**
     * Uma porta que acabou de ser solta: ninguém responde nela.
     */
    public function testWithoutRedisTheAnswerComesFromTmdb(): void
    {
        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($free);
        $address = (string) stream_socket_get_name($free, false);
        fclose($free);
        $cache = $this->cache(new RedisAdapter(RedisAdapter::createConnection("redis://{$address}?timeout=0.5", ['lazy' => true])));

        self::assertSame(['id' => 1], $cache->remember('/movie/1', $this->tmdb(['id' => 1])));
        self::assertSame(['id' => 1], $cache->remember('/movie/1', $this->tmdb(['id' => 1])));
        self::assertSame(2, $this->asked);
    }

    public function testAWrongAddressOfRedisDoesNotStopTheApi(): void
    {
        $cache = new TmdbAnswerCache(
            static fn(): CacheItemPoolInterface => new RedisAdapter(RedisAdapter::createConnection('localhost', ['lazy' => true])),
            new NullLogger(),
            '300',
        );

        self::assertSame(['id' => 1], $cache->remember('/movie/1', $this->tmdb(['id' => 1])));
    }

    private function cache(CacheItemPoolInterface $pool, string $seconds = '300'): TmdbAnswerCache
    {
        return new TmdbAnswerCache(static fn(): CacheItemPoolInterface => $pool, new NullLogger(), $seconds);
    }

    /**
     * @param array<mixed> $answer
     *
     * @return Closure(): array<mixed>
     */
    private function tmdb(array $answer): Closure
    {
        return function () use ($answer): array {
            ++$this->asked;

            return $answer;
        };
    }
}
