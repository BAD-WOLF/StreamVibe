<?php

declare(strict_types = 1);

namespace App\Application\Authentication\Port;

use Closure;

/**
 * Porta dos emails que saem depois da resposta, nas rotas públicas de conta
 * (cadastro, reenvio da confirmação e troca de senha).
 *
 * Mandar um email leva um tempo que dá para medir: com ele dentro da
 * requisição, a de um email que tem conta demoraria mais que a de um que não
 * tem. Por isso o servidor de email é conferido em todas (e a queda dele
 * continua respondendo 503, para qualquer email), e o envio fica para depois.
 *
 * A implementação é Infrastructure\Security\AfterResponseEmailQueue.
 *
 * NOTA (dez/2026): criada na revisão de segurança da fase 6.
 */
interface AccountEmailQueueInterface
{
    /**
     * Confere que o servidor de email atende agora.
     *
     * @return void
     *
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    public function ensureAvailable(): void;

    /**
     * Guarda uma tarefa para depois da resposta, no idioma desta requisição.
     *
     * @param \Closure(): void $send
     *
     * @return void
     */
    public function sendAfterResponse(Closure $send): void;
}
