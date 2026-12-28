<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Closure;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Conta tentativas em janelas de tamanho fixo. Cada chave tem a sua, que
 * começa na primeira tentativa; quando ela enche, as próximas esperam a
 * janela acabar.
 *
 * O cache guarda, em cada chave, o número de tentativas e quando a janela
 * acaba. Quem usa manda as chaves já como hash: nem email nem IP em claro.
 *
 * NOTA (dez/2026): saiu do LoginAttemptLimiter, para o AccountRequestLimiter
 * contar do mesmo jeito.
 */
final readonly class AttemptCounter
{
    /**
     * Quantos arquivos de trava existem, no máximo (os grupos se dividem entre eles).
     */
    private const int LOCK_FILES = 64;

    /**
     * @param \Psr\Cache\CacheItemPoolInterface $cache
     * @param \Psr\Clock\ClockInterface         $clock
     * @param int                               $windowSeconds duração da janela, a partir da primeira tentativa
     */
    public function __construct(
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private int $windowSeconds,
    ) {
    }

    /**
     * O endereço que conta: o IPv4 inteiro; de um IPv6, só a rede (/64), que é
     * o que um provedor entrega a cada cliente. Sem isso, quem tem uma ganharia
     * um limite novo por endereço, e são 2^64 deles.
     *
     * @param string $ip
     *
     * @return string
     */
    public static function networkOf(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? $ip : IpUtils::anonymize($ip, 0, 8);
    }

    /**
     * Segundos até haver vaga em todas as chaves; 0 quando já há.
     *
     * @param array<string, int> $limits chave => tentativas que cabem na janela
     *
     * @return int
     */
    public function secondsUntilAllowed(array $limits): int
    {
        $now = $this->now();
        $wait = 0;

        foreach ($limits as $key => $max) {
            $window = $this->openWindow($key, $now);

            if ($window !== null && $window['attempts'] >= $max) {
                $wait = max($wait, $window['reset_at'] - $now);
            }
        }

        return $wait;
    }

    /**
     * Conta uma tentativa em todas as chaves. Devolve 0 quando ela pode seguir,
     * ou os segundos que faltam quando alguma já está cheia — e aí não conta
     * em nenhuma.
     *
     * @param string             $group  as tentativas do mesmo grupo passam uma de cada vez
     * @param array<string, int> $limits chave => tentativas que cabem na janela
     *
     * @return int
     */
    public function attempt(string $group, array $limits): int
    {
        return $this->oneAtATime($group, function () use ($limits): int {
            $wait = $this->secondsUntilAllowed($limits);

            if ($wait === 0) {
                foreach (array_keys($limits) as $key) {
                    $this->add($key, 1);
                }
            }

            return $wait;
        });
    }

    /**
     * Desfaz tentativas: zera a contagem de uma chave e devolve uma à outra.
     *
     * @param string $group
     * @param string $keyToClear
     * @param string $keyToGiveBack
     *
     * @return void
     */
    public function release(string $group, string $keyToClear, string $keyToGiveBack): void
    {
        $this->oneAtATime($group, function () use ($keyToClear, $keyToGiveBack): int {
            $this->cache->deleteItem($keyToClear);
            $this->add($keyToGiveBack, -1);

            return 0;
        });
    }

    /**
     * Soma na contagem da chave, na janela que está aberta ou numa nova.
     *
     * @param string $key
     * @param int    $attempts
     *
     * @return void
     */
    private function add(string $key, int $attempts): void
    {
        $now = $this->now();
        $window = $this->openWindow($key, $now) ?? [
            'attempts' => 0,
            'reset_at' => $now + $this->windowSeconds,
        ];
        $window['attempts'] = max(0, $window['attempts'] + $attempts);

        $item = $this->cache->getItem($key);
        $item->set($window);
        $item->expiresAfter(max(1, $window['reset_at'] - $now));
        $this->cache->save($item);
    }

    /**
     * Roda uma tarefa de cada vez por grupo, em todos os processos do PHP deste
     * servidor (a contagem também é dele: fica nos arquivos do cache). Sem
     * poder criar o arquivo da trava, roda direto.
     *
     * @param string         $group
     * @param \Closure(): int $task
     *
     * @return int
     */
    private function oneAtATime(string $group, Closure $task): int
    {
        $file = sys_get_temp_dir().'/streamvibe-attempts-'.(crc32($group) % self::LOCK_FILES).'.lock';
        $lock = @fopen($file, 'c');

        if ($lock === false) {
            return $task();
        }

        try {
            flock($lock, LOCK_EX);

            return $task();
        } finally {
            fclose($lock);
        }
    }

    /**
     * A janela guardada na chave, se ela ainda não acabou.
     *
     * @param string $key
     * @param int    $now
     *
     * @return array{attempts: int, reset_at: int}|null
     */
    private function openWindow(string $key, int $now): ?array
    {
        $item = $this->cache->getItem($key);

        if (!$item->isHit()) {
            return null;
        }

        $window = $item->get();

        if (
            !is_array($window)
            || !is_int($window['attempts'] ?? null)
            || !is_int($window['reset_at'] ?? null)
            || $window['reset_at'] <= $now
        ) {
            return null;
        }

        return ['attempts' => $window['attempts'], 'reset_at' => $window['reset_at']];
    }

    /**
     * @return int
     */
    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
