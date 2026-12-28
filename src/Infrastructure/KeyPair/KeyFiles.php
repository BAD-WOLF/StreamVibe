<?php

declare(strict_types = 1);

namespace App\Infrastructure\KeyPair;

use App\Infrastructure\File\FlushedFile;
use App\Infrastructure\File\StorageException;
use DateTimeImmutable;
use SensitiveParameter;
use Throwable;

/**
 * Os arquivos de chaves no disco, para o par do JWT e o do cofre:
 *
 * - cada arquivo é trocado de uma vez (um temporário na mesma pasta, já no
 *   disco, e rename()): ninguém lê uma chave pela metade, nem com a máquina
 *   desligando no meio;
 * - os anteriores vão antes para a pasta de cópias, fora do git e da imagem,
 *   legíveis só por quem roda a API;
 * - se algo falhar no meio, os anteriores voltam.
 *
 * NOTA (dez/2026): saiu do OpenSslJwtKeyPairStore quando o cofre passou a
 * precisar do mesmo.
 */
final class KeyFiles
{
    /**
     * @param string $path
     *
     * @return string|null
     */
    public static function read(string $path): ?string
    {
        $content = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        return $content === false ? null : $content;
    }

    /**
     * Dá para criar arquivos em todas estas pastas (ou nas que faltam delas)?
     *
     * @param list<string> $directories
     *
     * @return bool
     */
    public static function writable(array $directories): bool
    {
        foreach ($directories as $directory) {
            while (!is_dir($directory) && dirname($directory) !== $directory) {
                $directory = dirname($directory);
            }

            if (!is_writable($directory)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Faz uma troca de chaves por vez: quem chega no meio da outra espera.
     *
     * NOTA (dez/2026): duas trocas no mesmo instante podiam deixar a chave privada de
     * uma com a pública da outra.
     *
     * @param string           $backupDirectory
     * @param callable(): void $change
     *
     * @return void
     */
    public static function oneAtATime(string $backupDirectory, callable $change): void
    {
        self::makeDirectory($backupDirectory, 0700);
        $lock = @fopen($backupDirectory.'/.lock', 'c');

        if ($lock === false) {
            throw new StorageException('Could not write in the directory of the key files');
        }

        try {
            flock($lock, LOCK_EX);
            $change();
        } finally {
            fclose($lock);
        }
    }

    /**
     * Grava os arquivos e roda o $onReplaced; ou tudo vale, ou nada muda.
     *
     * @param array<string, array{content: string, mode: int}> $files caminho => o conteúdo novo e a permissão de um arquivo que ainda não existe
     * @param string $backupDirectory
     * @param callable(): void $onReplaced
     *
     * @return void
     */
    public static function replace(#[SensitiveParameter] array $files, string $backupDirectory, callable $onReplaced): void
    {
        $previous = [];

        foreach (array_keys($files) as $path) {
            $previous[$path] = self::read($path);
        }

        self::backup($previous, $backupDirectory);

        try {
            foreach ($files as $path => $file) {
                self::write($path, $file['content'], $file['mode']);
            }

            $onReplaced();
        } catch (Throwable $failure) {
            foreach ($previous as $path => $content) {
                if ($content === null) {
                    @unlink($path);
                } else {
                    self::write($path, $content, 0600);
                }
            }

            throw $failure;
        }
    }

    /**
     * @param array<string, string|null> $files caminho => conteúdo
     * @param string $backupDirectory
     *
     * @return void
     */
    private static function backup(#[SensitiveParameter] array $files, string $backupDirectory): void
    {
        $files = array_filter($files, static fn(?string $content): bool => $content !== null);

        if ($files === []) {
            return;
        }

        $directory = $backupDirectory.'/'.(new DateTimeImmutable())->format('Ymd-His-u');
        self::makeDirectory($directory, 0700);

        foreach ($files as $path => $content) {
            self::write($directory.'/'.basename($path), $content, 0600);
        }
    }

    /**
     * Grava de uma vez, mantendo a permissão e o dono do arquivo que estava lá.
     *
     * @param string $path
     * @param string $content
     * @param int $mode para um arquivo novo
     *
     * @return void
     */
    private static function write(string $path, #[SensitiveParameter] string $content, int $mode): void
    {
        clearstatcache();
        $current = is_file($path) ? stat($path) : false;
        self::makeDirectory(dirname($path), 0755);
        $temporary = tempnam(dirname($path), '.key');

        if ($temporary === false || dirname($temporary) !== rtrim((string) realpath(dirname($path)), '/')) {
            if ($temporary !== false) {
                @unlink($temporary);
            }

            throw new StorageException('Could not write in the directory of the key files');
        }

        if ($current !== false) {
            @chown($temporary, $current['uid']);
            @chgrp($temporary, $current['gid']);
        }

        if (
            !FlushedFile::write($temporary, $content)
            || !chmod($temporary, $current === false ? $mode : $current['mode'] & 0777)
            || !rename($temporary, $path)
        ) {
            @unlink($temporary);

            throw new StorageException('Could not write a key file');
        }

        // Os do cofre são arquivos PHP: o OPcache ainda serviria o anterior.
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * @param string $directory
     * @param int $mode
     *
     * @return void
     */
    private static function makeDirectory(string $directory, int $mode): void
    {
        if (!is_dir($directory) && !@mkdir($directory, $mode, true) && !is_dir($directory)) {
            throw new StorageException('Could not create the directory of the key files');
        }
    }
}
