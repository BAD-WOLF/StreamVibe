<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Conta as tentativas de login e diz quanto falta para a próxima poder ser
 * feita.
 *
 * São duas contagens (AttemptCounter), cada uma numa janela fixa de
 * WINDOW_SECONDS que começa na primeira falha:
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
final readonly class LoginAttemptLimiter
{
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

    private AttemptCounter $counter;

    /**
     * @param \Psr\Cache\CacheItemPoolInterface $cache pool cache.login_throttling (config/packages/cache.yaml)
     * @param \Psr\Clock\ClockInterface         $clock
     */
    public function __construct(CacheItemPoolInterface $cache, ClockInterface $clock)
    {
        $this->counter = new AttemptCounter($cache, $clock, self::WINDOW_SECONDS);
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
    public function secondsUntilAllowed(string $ip, ?string $email): int
    {
        return $this->counter->secondsUntilAllowed($this->limits($ip, $email));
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
    public function attempt(string $ip, ?string $email): int
    {
        return $this->counter->attempt($this->group($ip), $this->limits($ip, $email));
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
    public function recordSuccess(string $ip, string $email): void
    {
        $this->counter->release($this->group($ip), $this->accountKey($ip, $email), $this->ipKey($ip));
    }

    /**
     * As contagens que valem para a tentativa: chave => limite de falhas.
     *
     * @param string      $ip
     * @param string|null $email
     *
     * @return array<string, int>
     */
    private function limits(string $ip, ?string $email): array
    {
        $limits = [$this->ipKey($ip) => self::MAX_FAILURES_PER_IP];

        if ($email !== null) {
            $limits[$this->accountKey($ip, $email)] = self::MAX_FAILURES_PER_ACCOUNT;
        }

        return $limits;
    }

    /**
     * @param string $ip
     *
     * @return string
     */
    private function group(string $ip): string
    {
        return 'login-'.AttemptCounter::networkOf($ip);
    }

    /**
     * @param string $ip
     *
     * @return string
     */
    private function ipKey(string $ip): string
    {
        return 'ip_'.hash('sha256', AttemptCounter::networkOf($ip));
    }

    /**
     * @param string $ip
     * @param string $email
     *
     * @return string
     */
    private function accountKey(string $ip, string $email): string
    {
        return 'account_'.hash('sha256', AttemptCounter::networkOf($ip).'|'.mb_strtolower(trim($email)));
    }
}
