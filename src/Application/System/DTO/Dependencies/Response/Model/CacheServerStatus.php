<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Dependencies\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * O Redis (`data.redis` de GET /system/dependencies):
 *
 *     {"reachable": true, "latency_ms": 0.42, "error": null, "version": "8.2.1",
 *      "used_bytes": 1310720, "max_bytes": 134217728,
 *      "answers": 42, "hits": 380, "misses": 42, "seconds": 300}
 *
 * - reachable false: ele não atende; error traz o motivo (com os segredos
 *   trocados por "***"). O site continua: as perguntas vão direto ao TMDB;
 * - reachable null: está desligado (seconds 0), e ninguém o procura, ou o
 *   REDIS_URL aponta para mais de um servidor;
 * - max_bytes: até onde a memória dele vai; null quando não tem limite;
 * - answers: quantas respostas do TMDB estão guardadas agora;
 * - hits e misses: quantas perguntas ele respondeu e quantas foram ao TMDB,
 *   desde que ligou;
 * - seconds: por quanto tempo cada resposta fica guardada (o
 *   MOVIE_CACHE_SECONDS).
 *
 * Só reachable true traz os números dele; nos outros casos eles vêm null.
 *
 * NOTA (dez/2026): criado com o Redis.
 */
final class CacheServerStatus
{
    /**
     * @param bool|null   $reachable
     * @param float|null  $latencyMs
     * @param string|null $error
     * @param string|null $version
     * @param int|null    $usedBytes
     * @param int|null    $maxBytes
     * @param int|null    $answers
     * @param int|null    $hits
     * @param int|null    $misses
     * @param int         $seconds
     */
    public function __construct(
        public private(set) ?bool $reachable {
            /**
             * @return bool|null
             */ get => $this->reachable;
        },
        #[SerializedName('latency_ms')]
        public private(set) ?float $latencyMs {
            /**
             * @return float|null
             */ get => $this->latencyMs;
        },
        public private(set) ?string $error {
            /**
             * @return string|null
             */ get => $this->error;
        },
        public private(set) ?string $version {
            /**
             * @return string|null
             */ get => $this->version;
        },
        #[SerializedName('used_bytes')]
        public private(set) ?int $usedBytes {
            /**
             * @return int|null
             */ get => $this->usedBytes;
        },
        #[SerializedName('max_bytes')]
        public private(set) ?int $maxBytes {
            /**
             * @return int|null
             */ get => $this->maxBytes;
        },
        public private(set) ?int $answers {
            /**
             * @return int|null
             */ get => $this->answers;
        },
        public private(set) ?int $hits {
            /**
             * @return int|null
             */ get => $this->hits;
        },
        public private(set) ?int $misses {
            /**
             * @return int|null
             */ get => $this->misses;
        },
        public private(set) int $seconds {
            /**
             * @return int
             */ get => $this->seconds;
        },
    ) {
    }

    /**
     * O mesmo estado com outra mensagem de erro (a original sem os segredos).
     *
     * @param string|null $error
     *
     * @return self
     */
    public function withError(?string $error): self
    {
        return new self(
            reachable: $this->reachable,
            latencyMs: $this->latencyMs,
            error: $error,
            version: $this->version,
            usedBytes: $this->usedBytes,
            maxBytes: $this->maxBytes,
            answers: $this->answers,
            hits: $this->hits,
            misses: $this->misses,
            seconds: $this->seconds,
        );
    }
}
