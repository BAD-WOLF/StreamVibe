<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Domain\Exception\RateLimitExceededException;
use App\Domain\User\Entity\User;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Implementação da AccountRequestLimiterInterface com duas contagens
 * (AttemptCounter), numa janela de uma hora que começa no primeiro pedido:
 * - o email, venha de onde vier: MAX_PER_EMAIL mensagens por hora na caixa
 *   de entrada de alguém, somadas as três rotas;
 * - o IP: MAX_PER_IP pedidos, para quem testa uma lista de emails.
 *
 * O IP é o Request::getClientIp(): atrás de um proxy, ele só é o do cliente
 * com o proxy configurado como confiável (TRUSTED_PROXIES).
 *
 * NOTA (dez/2026): criado na revisão de segurança da fase 6. Só o nginx de
 * produção limitava estas rotas, por IP, a uma requisição por segundo.
 */
final readonly class AccountRequestLimiter implements AccountRequestLimiterInterface {
    /**
     * Pedidos para um mesmo email, por janela.
     */
    public const int MAX_PER_EMAIL = 5;

    /**
     * Pedidos de um mesmo IP, para qualquer email, por janela.
     */
    public const int MAX_PER_IP = 30;

    /**
     * Duração da janela, a partir do primeiro pedido (1 hora).
     */
    public const int WINDOW_SECONDS = 3600;

    private AttemptCounter $counter;

    /**
     * @param \Psr\Cache\CacheItemPoolInterface                  $cache pool cache.account_requests (config/packages/cache.yaml)
     * @param \Psr\Clock\ClockInterface                          $clock
     * @param \Symfony\Component\HttpFoundation\RequestStack     $requestStack
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        CacheItemPoolInterface $cache,
        ClockInterface $clock,
        private RequestStack $requestStack,
        private TranslatorInterface $translator,
    ) {
        $this->counter = new AttemptCounter($cache, $clock, self::WINDOW_SECONDS);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function attempt(string $email): void {
        $ip = $this->requestStack->getMainRequest()?->getClientIp() ?? '';

        $wait = $this->counter->attempt('account-requests', [
            'ip_' . hash('sha256', AttemptCounter::networkOf($ip)) => self::MAX_PER_IP,
            'email_' . hash('sha256', User::normalizeEmail($email)) => self::MAX_PER_EMAIL,
        ]);

        if ($wait > 0) {
            throw new RateLimitExceededException(
                message: $this->translator->trans('Too many emails requested. Wait a while and try again.'),
                context: ['retry_after' => $wait],
            );
        }
    }
}
