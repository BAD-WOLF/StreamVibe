<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Server\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Um disco e as pastas em que ele está montado (`data.disks` de
 * GET /system/server):
 *
 *     {"mount_points": ["/app/config", "/app/src"], "filesystem": "ext4",
 *      "total_bytes": 510770802688, "free_bytes": 120394473472}
 *
 * filesystem é o tipo da montagem (/proc/self/mountinfo): "overlay" é o
 * disco do próprio contêiner; uma pasta do Windows montada pelo WSL costuma
 * aparecer como "9p" (bem mais lenta). As montagens virtuais (/proc, /sys,
 * /dev, /run), as de um arquivo só (/etc/hosts...), as de memória (tmpfs) e
 * as imagens só de leitura (squashfs, sempre 100% cheias) ficam de fora.
 *
 * NOTA (nov/2026): criado com o painel do sistema (ROLE_DEV).
 *
 * NOTA (dez/2026): mount_points, no lugar de mount_point. Cada pasta que o
 * Docker monta aparecia como um disco, com os mesmos números.
 */
final class DiskInfo {
    /**
     * @param list<string> $mountPoints
     * @param string       $filesystem
     * @param int          $totalBytes
     * @param int          $freeBytes
     */
    public function __construct(
        #[SerializedName('mount_points')]
        public private(set) array $mountPoints {
            /**
             * @return list<string>
             */ get => $this->mountPoints;
        },
        public private(set) string $filesystem {
            /**
             * @return string
             */ get => $this->filesystem;
        },
        #[SerializedName('total_bytes')]
        public private(set) int $totalBytes {
            /**
             * @return int
             */ get => $this->totalBytes;
        },
        #[SerializedName('free_bytes')]
        public private(set) int $freeBytes {
            /**
             * @return int
             */ get => $this->freeBytes;
        },
    ) {
    }
}
