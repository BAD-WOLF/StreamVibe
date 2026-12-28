<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Processes\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do ListProcessesUseCase (GET /system/processes): os processos,
 * em ordem de PID, e o tamanho da máquina, para calcular quanto dela cada
 * um usa.
 *
 *     {"whole_machine": true, "memory_total_bytes": 16624349184,
 *      "cpu_total_seconds": 691200.8,
 *      "processes": [{"pid": 1, "name": "systemd", "state": "sleeping", ...}, ...]}
 *
 * - whole_machine: false quando a API só enxerga o próprio contêiner. É o
 *   padrão do Docker: o PID 1 é o processo principal dele, e os da máquina
 *   não aparecem. Com `pid: "host"` no serviço (compose.override.yaml, em
 *   dev) aparecem todos;
 * - cpu_total_seconds: o tempo de todas as CPUs desde que a máquina ligou.
 *   O uso de CPU de um processo agora é o que o cpu_seconds dele cresceu
 *   entre duas leituras dividido pelo que este cresceu;
 * - memory_total_bytes e cpu_total_seconds: null quando o /proc não deixa ler.
 *
 * NOTA (nov/2026): criado com o painel do sistema (ROLE_DEV).
 *
 * NOTA (dez/2026): os processos da máquina inteira.
 */
final class ListProcessesResponse
{
    /**
     * @param bool                                                                   $wholeMachine
     * @param int|null                                                               $memoryTotalBytes
     * @param float|null                                                             $cpuTotalSeconds
     * @param list<\App\Application\System\DTO\Processes\Response\Model\ProcessInfo> $processes
     * @param string|null                                                            $message
     */
    public function __construct(
        #[SerializedName('whole_machine')]
        public private(set) bool $wholeMachine {
            /**
             * @return bool
             */ get => $this->wholeMachine;
        },
        #[SerializedName('memory_total_bytes')]
        public private(set) ?int $memoryTotalBytes {
            /**
             * @return int|null
             */ get => $this->memoryTotalBytes;
        },
        #[SerializedName('cpu_total_seconds')]
        public private(set) ?float $cpuTotalSeconds {
            /**
             * @return float|null
             */ get => $this->cpuTotalSeconds;
        },
        public private(set) array $processes {
            /**
             * @return list<\App\Application\System\DTO\Processes\Response\Model\ProcessInfo>
             */ get => $this->processes;
        },
        #[Ignore]
        public private(set) ?string $message = null {
            /**
             * @return string|null
             */ get => $this->message;
        },
    ) {
    }

    /**
     * @param bool                                                                   $wholeMachine
     * @param int|null                                                               $memoryTotalBytes
     * @param float|null                                                             $cpuTotalSeconds
     * @param list<\App\Application\System\DTO\Processes\Response\Model\ProcessInfo> $processes
     * @param string|null                                                            $message
     *
     * @return self
     */
    public static function success(
        bool $wholeMachine,
        ?int $memoryTotalBytes,
        ?float $cpuTotalSeconds,
        array $processes,
        ?string $message = null,
    ): self {
        return new self(
            wholeMachine: $wholeMachine,
            memoryTotalBytes: $memoryTotalBytes,
            cpuTotalSeconds: $cpuTotalSeconds,
            processes: $processes,
            message: $message,
        );
    }
}
