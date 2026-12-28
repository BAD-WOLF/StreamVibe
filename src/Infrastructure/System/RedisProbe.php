<?php

declare(strict_types = 1);

namespace App\Infrastructure\System;

use App\Application\System\DTO\Dependencies\Response\Model\CacheServerStatus;
use App\Application\System\Port\CacheServerProbeInterface;
use App\Infrastructure\ExternalServices\TmdbAnswerCache;
use Psr\Cache\CacheException;
use Redis;
use RedisException;
use SensitiveParameter;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * Implementação da CacheServerProbeInterface com a extensão redis: abre uma
 * conexão com o mesmo REDIS_URL do cache.tmdb (e os mesmos limites de tempo) e
 * lê o DBSIZE e o INFO.
 *
 * NOTA (dez/2026): criada com o Redis.
 */
final readonly class RedisProbe implements CacheServerProbeInterface
{
    /**
     * @param string                                               $url
     * @param \App\Infrastructure\ExternalServices\TmdbAnswerCache $answers quem usa o Redis, e por quanto tempo
     */
    public function __construct(
        #[SensitiveParameter]
        private string $url,
        private TmdbAnswerCache $answers,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @psalm-suppress UndefinedClass a conexão do Symfony também pode ser do Predis ou do Relay, que não usamos
     */
    #[\Override]
    public function probe(): CacheServerStatus
    {
        if ($this->answers->seconds === 0) {
            return $this->withoutNumbers(null);
        }

        $started = hrtime(true);

        try {
            $redis = RedisAdapter::createConnection($this->url);

            // com mais de um servidor não há um número só
            if (!$redis instanceof Redis) {
                return $this->withoutNumbers(null);
            }

            $answers = $redis->dbSize();
            $latency = round((hrtime(true) - $started) / 1_000_000, 2);
            $info = $redis->info();
        } catch (CacheException|RedisException $exception) {
            return $this->withoutNumbers(false, $exception->getMessage());
        }

        $info = is_array($info) ? $info : [];
        $version = $info['redis_version'] ?? null;
        $maxBytes = $this->number($info, 'maxmemory');

        return new CacheServerStatus(
            reachable: true,
            latencyMs: $latency,
            error: null,
            version: is_string($version) ? $version : null,
            usedBytes: $this->number($info, 'used_memory'),
            // o Redis diz 0 quando não tem limite
            maxBytes: $maxBytes === 0 ? null : $maxBytes,
            answers: is_int($answers) ? $answers : null,
            hits: $this->number($info, 'keyspace_hits'),
            misses: $this->number($info, 'keyspace_misses'),
            seconds: $this->answers->seconds,
        );
    }

    /**
     * @param bool|null   $reachable
     * @param string|null $error
     *
     * @return \App\Application\System\DTO\Dependencies\Response\Model\CacheServerStatus
     */
    private function withoutNumbers(?bool $reachable, ?string $error = null): CacheServerStatus
    {
        return new CacheServerStatus(
            reachable: $reachable,
            latencyMs: null,
            error: $error,
            version: null,
            usedBytes: null,
            maxBytes: null,
            answers: null,
            hits: null,
            misses: null,
            seconds: $this->answers->seconds,
        );
    }

    /**
     * @param array<mixed> $info
     * @param string       $name
     *
     * @return int|null null quando o servidor não diz
     */
    private function number(array $info, string $name): ?int
    {
        $value = $info[$name] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
