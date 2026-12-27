<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Closure;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Conta as tentativas de login e diz quanto falta para a próxima poder ser
 * feita.
 *
 * São duas contagens, cada uma numa janela fixa de WINDOW_SECONDS que
 * começa na primeira falha:
 * - IP + email: quem erra a senha de uma conta. Com
 *   MAX_FAILURES_PER_ACCOUNT falhas, aquele IP não tenta mais aquela conta
 *   até a janela acabar;
 * - só o IP: quem testa muitas contas com senhas vazadas de outros sites
 *   (credential stuffing). Com MAX_FAILURES_PER_IP falhas, o IP não tenta
 *   nenhuma conta até a janela acabar.
 *
 * A tentativa conta antes de a senha ser conferida (attempt()), uma de cada
 * vez por IP: várias ao mesmo tempo não passam do limite. O login certo
 * desfaz a contagem dele no IP e zera a da conta (recordSuccess()). Zerar
 * também a do IP deixaria quem tem uma conta válida "limpar" o IP entre uma
 * rodada de tentativas e outra.
 *
 * Um IPv6 conta pela rede (/64), que é o que um provedor entrega a cada
 * cliente: sem isso, quem tem uma ganharia um limite novo por endereço, e
 * são 2^64 deles.
 *
 * O cache guarda só hashes nas chaves (nem email nem IP em claro) e, no
 * valor, o número de falhas e quando a janela acaba.
 *
 * NOTA (nov/2026): criado para limitar as tentativas de login
 * (LoginThrottlingListener, firewall "login"). O login_throttling do
 * próprio Symfony faria o mesmo, mas exige o pacote symfony/rate-limiter,
 * que não está no composer.json. As regras são as do limitador padrão do
 * Symfony (IP + usuário, e só IP com 5x o limite), com janela de 15
 * minutos em vez de 1.
 *
 * NOTA (dez/2026): a tentativa contava só depois da senha errada. Pedidos ao
 * mesmo tempo liam a mesma contagem e passavam juntos (40 de uma vez: 8
 * senhas conferidas, com o limite em 5).
 */
final readonly class LoginAttemptLimiter {
    /**
     * Falhas de um IP numa mesma conta, por janela.
     */
    public const int MAX_FAILURES_PER_ACCOUNT = 5;

    /**
     * Falhas de um IP em qualquer conta, por janela.
     */
    public const int MAX_FAILURES_PER_IP = 25;

    /**
     * Duração da janela, a partir da primeira falha (15 minutos).
     */
    public const int WINDOW_SECONDS = 900;

    /**
     * Quantos arquivos de trava existem, no máximo (os IPs se dividem entre eles).
     */
    private const int LOCK_FILES = 64;

    /**
     * @param \Psr\Cache\CacheItemPoolInterface $cache pool cache.login_throttling (config/packages/cache.yaml)
     * @param \Psr\Clock\ClockInterface         $clock
     */
    public function __construct(
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Segundos até o IP poder tentar de novo (nessa conta, quando o email
     * é conhecido); 0 quando ele pode tentar agora.
     *
     * @param string      $ip
     * @param string|null $email null quando a tentativa não informou um usuário
     *
     * @return int
     */
    public function secondsUntilAllowed(string $ip, ?string $email): int {
        $now = $this->now();
        $wait = 0;

        foreach ($this->counters($ip, $email) as $key => $maxFailures) {
            $window = $this->openWindow($key, $now);

            if ($window !== null && $window['failures'] >= $maxFailures) {
                $wait = max($wait, $window['reset_at'] - $now);
            }
        }

        return $wait;
    }

    /**
     * Conta uma tentativa que vai começar (nas duas contagens; só na do IP,
     * quando não há email). Devolve 0 quando ela pode seguir, ou os segundos
     * que faltam quando já passou do limite — e aí ela não conta de novo.
     *
     * @param string      $ip
     * @param string|null $email
     *
     * @return int
     */
    public function attempt(string $ip, ?string $email): int {
        return $this->oneAtATime($ip, function () use ($ip, $email): int {
            $wait = $this->secondsUntilAllowed($ip, $email);

            if ($wait === 0) {
                foreach (array_keys($this->counters($ip, $email)) as $key) {
                    $this->add($key, 1);
                }
            }

            return $wait;
        });
    }

    /**
     * A tentativa era um login certo: zera a contagem da conta e devolve ao
     * IP a que ela gastou.
     *
     * @param string $ip
     * @param string $email
     *
     * @return void
     */
    public function recordSuccess(string $ip, string $email): void {
        $this->oneAtATime($ip, function () use ($ip, $email): int {
            $this->cache->deleteItem($this->accountKey($ip, $email));
            $this->add($this->ipKey($ip), -1);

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
    private function add(string $key, int $attempts): void {
        $now = $this->now();
        $window = $this->openWindow($key, $now) ?? [
            'failures' => 0,
            'reset_at' => $now + self::WINDOW_SECONDS,
        ];
        $window['failures'] = max(0, $window['failures'] + $attempts);

        $item = $this->cache->getItem($key);
        $item->set($window);
        $item->expiresAfter(max(1, $window['reset_at'] - $now));
        $this->cache->save($item);
    }

    /**
     * Roda uma tarefa de cada vez por IP, em todos os processos do PHP deste
     * servidor (a contagem também é dele: fica nos arquivos do cache). Sem
     * poder criar o arquivo da trava, roda direto.
     *
     * @param string         $ip
     * @param \Closure(): int $task
     *
     * @return int
     */
    private function oneAtATime(string $ip, Closure $task): int {
        $file = sys_get_temp_dir() . '/streamvibe-login-' . (crc32($this->networkOf($ip)) % self::LOCK_FILES) . '.lock';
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
     * As contagens que valem para a tentativa: chave => limite de falhas.
     *
     * @param string      $ip
     * @param string|null $email
     *
     * @return array<string, int>
     */
    private function counters(string $ip, ?string $email): array {
        $counters = [$this->ipKey($ip) => self::MAX_FAILURES_PER_IP];

        if ($email !== null) {
            $counters[$this->accountKey($ip, $email)] = self::MAX_FAILURES_PER_ACCOUNT;
        }

        return $counters;
    }

    /**
     * @param string $ip
     *
     * @return string
     */
    private function ipKey(string $ip): string {
        return 'ip_' . hash('sha256', $this->networkOf($ip));
    }

    /**
     * @param string $ip
     * @param string $email
     *
     * @return string
     */
    private function accountKey(string $ip, string $email): string {
        return 'account_' . hash('sha256', $this->networkOf($ip) . '|' . mb_strtolower(trim($email)));
    }

    /**
     * O IPv4 inteiro; de um IPv6, só a rede (/64).
     *
     * @param string $ip
     *
     * @return string
     */
    private function networkOf(string $ip): string {
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? $ip : IpUtils::anonymize($ip, 0, 8);
    }

    /**
     * A janela guardada na chave, se ela ainda não acabou.
     *
     * @param string $key
     * @param int    $now
     *
     * @return array{failures: int, reset_at: int}|null
     */
    private function openWindow(string $key, int $now): ?array {
        $item = $this->cache->getItem($key);

        if (!$item->isHit()) {
            return null;
        }

        $window = $item->get();

        if (
            !is_array($window)
            || !is_int($window['failures'] ?? null)
            || !is_int($window['reset_at'] ?? null)
            || $window['reset_at'] <= $now
        ) {
            return null;
        }

        return ['failures' => $window['failures'], 'reset_at' => $window['reset_at']];
    }

    /**
     * @return int
     */
    private function now(): int {
        return $this->clock->now()->getTimestamp();
    }
}
