<?php

declare(strict_types = 1);

namespace App\Infrastructure\ExternalServices;

use Closure;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Throwable;

/**
 * As respostas do TMDB, guardadas no Redis por alguns minutos e divididas por
 * todo mundo: só quem pede uma lista primeiro espera o TMDB.
 *
 * - Só entram respostas do TMDB, que são iguais para qualquer pessoa. Nunca um
 *   JWT, uma senha ou um dado de conta.
 * - Nada fica para sempre: cada resposta some sozinha depois de
 *   MOVIE_CACHE_SECONDS, e nunca passa de MAX_SECONDS, seja qual for o valor. Os
 *   filmes mudam no TMDB, e a mudança aparece aqui em minutos.
 * - Sem o Redis (parado, ou com o endereço errado) a pergunta vai direto ao TMDB,
 *   como era antes dele. Um erro do TMDB não é guardado.
 * - MOVIE_CACHE_SECONDS=0 desliga: o Redis nem é procurado. O owner muda no painel.
 *
 * NOTA (dez/2026): criado no lugar dos 5 minutos que o navegador de cada pessoa
 * guardava. Lá, toda primeira visita ainda esperava o TMDB.
 */
final readonly class TmdbAnswerCache
{
    public const int MAX_SECONDS = 3600;

    /**
     * Por quanto tempo cada resposta fica guardada; 0 = desligado.
     */
    public int $seconds;

    /**
     * @param \Closure(): \Psr\Cache\CacheItemPoolInterface $pool    o cache.tmdb (config/packages/cache.yaml)
     * @param \Psr\Log\LoggerInterface                      $logger
     * @param string                                        $seconds o MOVIE_CACHE_SECONDS que vale agora
     */
    public function __construct(
        #[AutowireServiceClosure('cache.tmdb')]
        private Closure $pool,
        private LoggerInterface $logger,
        string $seconds,
    ) {
        $this->seconds = max(0, min((int) $seconds, self::MAX_SECONDS));
    }

    /**
     * A resposta guardada para a pergunta ou, sem ela, a que $ask trouxer.
     *
     * @param string                   $question o endereço completo no TMDB, com o idioma e a página
     * @param \Closure(): array<mixed> $ask
     *
     * @return array<mixed>
     */
    public function remember(string $question, Closure $ask): array
    {
        $pool = $this->seconds > 0 ? $this->pool() : null;

        if (!$pool instanceof CacheItemPoolInterface) {
            return $ask();
        }

        // com o tempo na chave, um MOVIE_CACHE_SECONDS menor vale na hora, também para o
        // que já estava guardado
        $key = hash('sha256', $this->seconds.' '.$question);
        // um Redis que não responde conta como "não está guardada" (e vai para o log)
        $item = $pool->getItem($key);
        $stored = $item->get();

        if (is_array($stored)) {
            return $stored;
        }

        $answer = $ask();
        $pool->save($item->set($answer)->expiresAfter($this->seconds));

        return $answer;
    }

    /**
     * @return \Psr\Cache\CacheItemPoolInterface|null null com um REDIS_URL que não é um endereço
     */
    private function pool(): ?CacheItemPoolInterface
    {
        try {
            return ($this->pool)();
        } catch (Throwable $exception) {
            $this->logger->warning('Redis is not available, asking TMDB', ['error' => $exception->getMessage()]);

            return null;
        }
    }
}
