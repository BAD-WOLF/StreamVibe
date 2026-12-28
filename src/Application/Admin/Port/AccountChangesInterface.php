<?php

declare(strict_types = 1);

namespace App\Application\Admin\Port;

use Closure;

/**
 * Porta para mudar contas uma de cada vez: papel, bloqueio, exclusão e
 * confirmação do email.
 *
 * As regras olham as contas antes de gravar (quem pode mexer em quem, e o
 * último owner). Com duas mudanças no mesmo instante, as duas liam o estado de
 * antes: dois owners que se rebaixavam juntos passavam pela regra, e o sistema
 * ficava sem nenhum.
 *
 * NOTA (dez/2026): criada na segunda revisão da fase 2.
 */
interface AccountChangesInterface
{
    /**
     * Espera a vez e faz a mudança, inteira ou nada. $change lê as contas dentro
     * dela: o que foi lido antes de a vez chegar pode ter mudado.
     *
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    public function oneAtATime(Closure $change): mixed;
}
