<?php

declare(strict_types = 1);

namespace App\Application\System\Port;

use App\Application\System\DTO\Dependencies\Response\Model\CacheServerStatus;

/**
 * Porta para conferir o Redis (o do REDIS_URL), que guarda as respostas do TMDB
 * por alguns minutos. A implementação é Infrastructure\System\RedisProbe.
 *
 * NOTA (dez/2026): criada com o Redis.
 */
interface CacheServerProbeInterface
{
    /**
     * Abre a conexão e lê os números dele, sem mudar nada.
     *
     * @return \App\Application\System\DTO\Dependencies\Response\Model\CacheServerStatus
     */
    public function probe(): CacheServerStatus;
}
