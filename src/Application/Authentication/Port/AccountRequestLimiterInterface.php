<?php

declare(strict_types = 1);

namespace App\Application\Authentication\Port;

/**
 * Porta do limite das rotas públicas que mandam email (cadastro, reenvio da
 * confirmação e troca de senha). Sem ele, qualquer pessoa encheria a caixa
 * de entrada de outra, ou testaria uma lista de emails.
 *
 * O pedido conta com ou sem conta no email: a recusa também não diz se ela
 * existe. A implementação é Infrastructure\Security\AccountRequestLimiter.
 *
 * NOTA (dez/2026): criada na revisão de segurança da fase 6.
 */
interface AccountRequestLimiterInterface
{
    /**
     * Conta um pedido para o email.
     *
     * @param string $email
     *
     * @return void
     *
     * @throws \App\Domain\Exception\RateLimitExceededException quando o email ou o IP já pediu demais
     */
    public function attempt(string $email): void;
}
