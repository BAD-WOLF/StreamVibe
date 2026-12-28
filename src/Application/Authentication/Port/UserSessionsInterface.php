<?php

declare(strict_types = 1);

namespace App\Application\Authentication\Port;

use App\Domain\User\Entity\User;

/**
 * Porta para as sessões de uma conta. Uma sessão é um navegador em que a
 * pessoa entrou (App\Domain\Authentication\Entity\RefreshToken); a
 * implementação é o Infrastructure\Security\RefreshTokenSessions.
 *
 * Encerrar vale na hora: o access token que o navegador já tem leva o número
 * da sessão, e a API o recusa quando ela não existe mais
 * (Infrastructure\Security\AccessTokenSessionListener).
 *
 * NOTA (nov/2026): criada com a administração de contas.
 *
 * NOTA (dez/2026): activeOf(), no lugar da contagem, e revoke(), para
 * encerrar uma só. Saiu da administração para cá quando a própria pessoa passou a
 * ver as sessões dela, com o revokeOthers().
 */
interface UserSessionsInterface
{
    /**
     * As sessões que ainda valem, da usada há menos tempo para a mais antiga.
     *
     * @param \App\Domain\User\Entity\User $user
     *
     * @return list<\App\Domain\Authentication\Entity\RefreshToken>
     */
    public function activeOf(User $user): array;

    /**
     * Encerra uma sessão da conta.
     *
     * @param \App\Domain\User\Entity\User $user
     * @param int                          $sessionId
     *
     * @return bool false quando a conta não tem essa sessão
     */
    public function revoke(User $user, int $sessionId): bool;

    /**
     * Encerra todas.
     *
     * @param \App\Domain\User\Entity\User $user
     *
     * @return int quantas ainda valiam
     */
    public function revokeAllFor(User $user): int;

    /**
     * Encerra todas menos uma.
     *
     * @param \App\Domain\User\Entity\User $user
     * @param int|null                     $keep a que fica; null encerra todas
     *
     * @return int quantas das encerradas ainda valiam
     */
    public function revokeOthers(User $user, ?int $keep): int;

    /**
     * Quantas sessões ainda valem, de todas as contas.
     *
     * @return int
     */
    public function countActive(): int;
}
