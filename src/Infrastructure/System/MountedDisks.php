<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use App\Application\System\DTO\Server\Response\Model\DiskInfo;

/**
 * Os discos de uma máquina Linux, a partir do /proc/self/mountinfo.
 *
 * Ficam de fora os sistemas de arquivos virtuais, o que está em /proc, /sys,
 * /dev e /run, e as montagens de um arquivo só (o Docker monta /etc/hosts,
 * /etc/hostname...). As pastas montadas do mesmo disco (o mesmo dispositivo,
 * "maior:menor") saem juntas.
 *
 * NOTA (dez/2026): saiu do ProcServerInspector, que lê o resto da máquina.
 */
final readonly class MountedDisks
{
    private const array VIRTUAL_FILESYSTEMS = [
        'autofs', 'binfmt_misc', 'bpf', 'cgroup', 'cgroup2', 'configfs', 'debugfs', 'devpts', 'devtmpfs',
        'efivarfs', 'fusectl', 'hugetlbfs', 'mqueue', 'nsfs', 'proc', 'pstore', 'rpc_pipefs', 'securityfs',
        'selinuxfs', 'sysfs', 'tracefs',
        // memória, e não disco
        'ramfs', 'tmpfs',
        // imagens só de leitura (os snaps, um CD): sempre 100% cheias
        'cramfs', 'erofs', 'iso9660', 'squashfs',
    ];

    private const array VIRTUAL_PATHS = ['/proc', '/sys', '/dev', '/run'];

    private const int MAX_DISKS = 50;

    /**
     * @param string $mountInfo o conteúdo do /proc/self/mountinfo
     */
    public function __construct(
        private string $mountInfo,
    ) {
    }

    /**
     * @return list<\App\Application\System\DTO\Server\Response\Model\DiskInfo>
     */
    public function all(): array
    {
        // dispositivo e tipo => as pastas dele
        $byDevice = [];
        $types = [];

        foreach ($this->mounts() as $mountPoint => [$device, $type]) {
            if (is_dir($mountPoint)) {
                $byDevice["{$device} {$type}"][] = $mountPoint;
                $types["{$device} {$type}"] = $type;
            }
        }

        $disks = [];

        foreach (array_slice($byDevice, 0, self::MAX_DISKS) as $device => $mountPoints) {
            $total = @disk_total_space($mountPoints[0]);
            $free = @disk_free_space($mountPoints[0]);

            if (!is_float($total) || !is_float($free) || $total <= 0) {
                continue;
            }

            $disks[] = new DiskInfo(
                mountPoints: array_map(static fn(string $mountPoint): string => mb_scrub($mountPoint, 'UTF-8'), $mountPoints),
                filesystem: mb_scrub($types[$device], 'UTF-8'),
                totalBytes: (int) $total,
                freeBytes: (int) $free,
            );
        }

        return $disks;
    }

    /**
     * Ponto de montagem => [dispositivo, tipo], sem os do próprio Linux. Quando
     * há mais de uma montagem num ponto, vale a última.
     *
     * @return array<string, array{string, string}>
     */
    private function mounts(): array
    {
        $mounts = [];

        foreach (explode("\n", trim($this->mountInfo)) as $line) {
            $separator = strpos($line, ' - ');

            if ($separator === false) {
                continue;
            }

            $fields = explode(' ', substr($line, 0, $separator));
            $type = explode(' ', substr($line, $separator + 3))[0];

            if (count($fields) < 5 || in_array($type, self::VIRTUAL_FILESYSTEMS, true)) {
                continue;
            }

            $mountPoint = self::unescape($fields[4]);

            if (!self::isVirtualPath($mountPoint)) {
                $mounts[$mountPoint] = [$fields[2], $type];
            }
        }

        ksort($mounts, SORT_STRING);

        return $mounts;
    }

    /**
     * O mountinfo escapa espaço, tab, quebra de linha e barra invertida em
     * octal (\040, \011, \012, \134).
     *
     * @param string $path
     *
     * @return string
     */
    private static function unescape(string $path): string
    {
        return (string) preg_replace_callback('/\\\\([0-7]{3})/', static fn(array $match): string => chr((int) octdec($match[1])), $path);
    }

    /**
     * @param string $mountPoint
     *
     * @return bool
     */
    private static function isVirtualPath(string $mountPoint): bool
    {
        foreach (self::VIRTUAL_PATHS as $virtual) {
            if ($mountPoint === $virtual || str_starts_with($mountPoint, $virtual.'/')) {
                return true;
            }
        }

        return false;
    }
}
