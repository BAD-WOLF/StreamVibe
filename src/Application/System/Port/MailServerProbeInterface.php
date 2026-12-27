<?php

declare(strict_types = 1);

namespace App\Application\System\Port;

use App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus;

/**
 * Porta para conferir se o servidor de email (o do MAILER_DSN) aceita a
 * conexão, sem enviar nada. A implementação é
 * Infrastructure\System\MailerTransportProbe.
 *
 * NOTA (dez/2026): criada na revisão da fase 3.
 */
interface MailServerProbeInterface {
    /**
     * Abre a conexão, faz o login (se houver) e se despede.
     *
     * @return \App\Application\System\DTO\Dependencies\Response\Model\MailServerStatus
     */
    public function probe(): MailServerStatus;
}
