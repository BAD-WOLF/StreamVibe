<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Server\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Uma placa de rede e o que passou por ela desde que existe
 * (`data.network` de GET /system/server):
 *
 *     {"name": "eth0", "received_bytes": 73400320, "sent_bytes": 1048576}
 *
 * No Docker são as do contêiner. A velocidade de agora sai da diferença
 * entre duas leituras.
 *
 * NOTA (dez/2026): criada na revisão da fase 3.
 */
final class NetworkInterfaceInfo {
    /**
     * @param string $name
     * @param int    $receivedBytes
     * @param int    $sentBytes
     */
    public function __construct(
        public private(set) string $name {
            /**
             * @return string
             */ get => $this->name;
        },
        #[SerializedName('received_bytes')]
        public private(set) int $receivedBytes {
            /**
             * @return int
             */ get => $this->receivedBytes;
        },
        #[SerializedName('sent_bytes')]
        public private(set) int $sentBytes {
            /**
             * @return int
             */ get => $this->sentBytes;
        },
    ) {
    }
}
