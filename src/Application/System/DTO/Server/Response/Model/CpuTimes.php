<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Server\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * O tempo de CPU da máquina desde que ela ligou, somando todas as CPUs
 * (`data.host.cpu_times` de GET /system/server):
 *
 *     {"busy_seconds": 5312.4, "total_seconds": 691200.8}
 *
 * O uso de agora sai da diferença entre duas leituras: o que busy_seconds
 * cresceu dividido pelo que total_seconds cresceu.
 *
 * NOTA (dez/2026): criada na revisão da fase 3.
 */
final class CpuTimes {
    /**
     * @param float $busySeconds
     * @param float $totalSeconds
     */
    public function __construct(
        #[SerializedName('busy_seconds')]
        public private(set) float $busySeconds {
            /**
             * @return float
             */ get => $this->busySeconds;
        },
        #[SerializedName('total_seconds')]
        public private(set) float $totalSeconds {
            /**
             * @return float
             */ get => $this->totalSeconds;
        },
    ) {
    }
}
