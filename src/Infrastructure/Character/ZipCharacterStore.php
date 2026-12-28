<?php

declare(strict_types = 1);

namespace App\Infrastructure\Character;

use App\Application\Character\Port\CharacterStoreInterface;
use App\Application\Character\Shared\UnpackedCharacters;
use App\Domain\Exception\UserValidationException;
use App\Infrastructure\File\FlushedFile;
use App\Infrastructure\File\StorageException;
use GdImage;
use Symfony\Contracts\Translation\TranslatorInterface;
use UnexpectedValueException;
use ZipArchive;

/**
 * As personagens numa pasta da máquina (var/characters), fora do git e da
 * imagem Docker.
 *
 * - Nada do zip vai para o disco como veio: o GD abre cada imagem e a grava
 *   de novo em WebP. O que não é imagem (texto, SVG, zip dentro de zip) é
 *   ignorado.
 * - O zip traz a soma de verificação (CRC-32) de cada arquivo, e aqui ela é
 *   refeita: o ZipArchive não avisa quando o conteúdo não bate. Um arquivo
 *   estragado não é gravado e aparece na contagem; os outros continuam, e
 *   enviar o zip de novo só acrescenta o que faltou.
 * - O nome sai do conteúdo, não do zip: um "../" no nome não leva a lugar
 *   nenhum, e a mesma imagem enviada de novo não vira duas.
 * - Os limites por arquivo, em bytes e em pixels, são conferidos antes de
 *   abrir: um zip pequeno pode guardar algo enorme.
 * - De uma imagem animada fica o primeiro quadro.
 * - Uma imagem vazia ou cortada (a máquina desligou durante o envio) é como se
 *   não existisse: não vai para as telas, e enviar o zip de novo a refaz.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class ZipCharacterStore implements CharacterStoreInterface
{
    private const int MAX_FILES = 5000;

    private const int MAX_BYTES = 30 * 1024 * 1024;

    private const int MAX_PIXELS = 40_000_000;

    /** O lado maior, em px: 4 vezes o tamanho em que ela aparece, para telas de alta densidade. */
    private const int SIDE = 720;

    /** Sem diferença visível do original. Sem perda nenhuma demoraria o dobro e pesaria o dobro. */
    private const int QUALITY = 92;

    private const array TYPES = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF];

    /**
     * @param string $directory
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private string $directory,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function writable(): bool
    {
        $directory = $this->directory;

        while (!is_dir($directory) && dirname($directory) !== $directory) {
            $directory = dirname($directory);
        }

        return is_writable($directory) && class_exists(ZipArchive::class) && function_exists('imagewebp');
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function names(): array
    {
        return array_values(array_filter($this->files(), fn(string $name): bool => $this->path($name) !== null));
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function path(string $name): ?string
    {
        $path = $this->directory.'/'.$name;

        return self::isName($name) && self::isWhole($path) ? $path : null;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function unpack(string $zip): UnpackedCharacters
    {
        $archive = new ZipArchive();

        if ($archive->open($zip, ZipArchive::RDONLY) !== true) {
            throw $this->rejected('This is not a .zip file');
        }

        if ($archive->numFiles > self::MAX_FILES) {
            throw $this->rejected('This zip has too many files: send up to 5000 at a time');
        }

        $this->makeDirectory();
        $count = ['added' => 0, 'repeated' => 0, 'damaged' => 0, 'ignored' => 0];

        for ($index = 0; $index < $archive->numFiles; $index++) {
            /** @var array{name: string, size: int, crc: int}|false $entry */
            $entry = $archive->statIndex($index);

            if ($entry === false || self::isJunk($entry['name'])) {
                continue;
            }

            // Cada imagem tem o tempo dela: o limite do PHP é por requisição.
            set_time_limit(30);
            $count[$this->save($archive, $index, $entry)]++;
        }

        $archive->close();

        if ($count['added'] + $count['repeated'] === 0) {
            throw $this->rejected(
                $count['damaged'] === 0 ? 'There is no image in this zip' : 'The images of this zip are damaged: zip them again and send the new file',
            );
        }

        return new UnpackedCharacters(...$count);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function clear(): int
    {
        $files = $this->files();

        foreach ($files as $name) {
            if (!@unlink($this->directory.'/'.$name)) {
                throw new StorageException('Could not delete a character');
            }
        }

        return count($files);
    }

    /**
     * Confere um arquivo do zip e, sendo uma imagem nova, a grava.
     *
     * @param \ZipArchive $archive
     * @param int $index
     * @param array{name: string, size: int, crc: int} $entry
     *
     * @return 'added'|'repeated'|'damaged'|'ignored'
     */
    private function save(ZipArchive $archive, int $index, array $entry): string
    {
        if ($entry['size'] > self::MAX_BYTES) {
            return 'ignored';
        }

        // Estragada no caminho (a soma não bate), o PHP devolve false e avisa. Em
        // dev o Symfony faz do aviso um erro, e o envio inteiro caía por causa dela.
        $content = @$archive->getFromIndex($index);

        if ($content === false || strlen($content) !== $entry['size'] || crc32($content) !== $entry['crc']) {
            return 'damaged';
        }

        $name = substr(hash('sha256', $content), 0, 32).'.webp';

        if ($this->path($name) !== null) {
            return 'repeated';
        }

        $content = self::firstFrame($content) ?? $content;
        $size = @getimagesizefromstring($content);

        // Diz que é imagem e não abre: já estava estragada antes de entrar no zip.
        if ($size === false) {
            return preg_match('/\.(png|jpe?g|webp|gif)$/iD', $entry['name']) === 1 ? 'damaged' : 'ignored';
        }

        if (!in_array($size[2], self::TYPES, true) || $size[0] * $size[1] > self::MAX_PIXELS) {
            return 'ignored';
        }

        $image = self::toWebp($content);

        if ($image === null) {
            return 'damaged';
        }

        $this->write($name, $image);

        return 'added';
    }

    /**
     * A imagem em WebP; null = não dá para abrir.
     *
     * @param string $content
     *
     * @return string|null
     */
    private static function toWebp(string $content): ?string
    {
        $image = @imagecreatefromstring($content);

        if ($image === false) {
            return null;
        }

        ob_start();
        $written = imagewebp(self::shrink($image), null, self::QUALITY);
        $webp = (string) ob_get_clean();

        return $written && $webp !== '' ? $webp : null;
    }

    /**
     * O primeiro quadro de um WebP animado, como um WebP comum; null = não é
     * animado. O GD abre sozinho o primeiro quadro de um GIF e de um PNG, mas
     * recusa o WebP animado.
     *
     * Um WebP é uma lista de pedaços: nome (4 letras), tamanho (4 bytes) e
     * conteúdo. O pedaço ANMF guarda um quadro: posição, tamanho e duração
     * (16 bytes) e, depois, os mesmos pedaços de um WebP comum.
     *
     * @see https://developers.google.com/speed/webp/docs/riff_container
     *
     * @param string $content
     *
     * @return string|null
     */
    private static function firstFrame(string $content): ?string
    {
        if (!str_starts_with($content, 'RIFF') || substr($content, 8, 4) !== 'WEBP') {
            return null;
        }

        for ($at = 12; $at + 8 <= strlen($content); $at += 8 + $size + $size % 2) {
            $size = self::number($content, $at + 4);

            if (substr($content, $at, 4) === 'ANMF' && $size > 16) {
                $frame = substr($content, $at + 8, $size);
                // VP8X: o cabeçalho, com o aviso de que há transparência e o tamanho do quadro
                $image = 'VP8X'.pack('V', 10)."\x10\0\0\0".substr($frame, 6, 6).substr($frame, 16);

                return 'RIFF'.pack('V', strlen($image) + 4).'WEBP'.$image;
            }
        }

        return null;
    }

    /**
     * Uma cópia que cabe em SIDE x SIDE, com o fundo transparente mantido.
     *
     * @param \GdImage $image
     *
     * @return \GdImage
     */
    private static function shrink(GdImage $image): GdImage
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1.0, (float) self::SIDE / (float) max($width, $height));
        $newWidth = max(1, (int) round((float) $width * $scale));
        $newHeight = max(1, (int) round((float) $height * $scale));
        $copy = imagecreatetruecolor($newWidth, $newHeight);

        if ($copy === false) {
            throw new UnexpectedValueException('GD could not create an image');
        }

        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $copy;
    }

    /**
     * Grava de uma vez (temporário, já no disco, e rename()): ninguém lê meia
     * imagem, nem com a máquina desligando no meio.
     *
     * @param string $name
     * @param string $content
     *
     * @return void
     */
    private function write(string $name, string $content): void
    {
        $temporary = $this->directory.'/.'.$name;

        if (!FlushedFile::write($temporary, $content) || !rename($temporary, $this->directory.'/'.$name)) {
            @unlink($temporary);

            throw new StorageException('Could not save a character');
        }
    }

    /**
     * @return void
     */
    private function makeDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new StorageException('Could not create the directory of the characters');
        }
    }

    /**
     * @param string $message
     *
     * @return \App\Domain\Exception\UserValidationException
     */
    private function rejected(string $message): UserValidationException
    {
        return UserValidationException::multipleValidationErrors(['file' => $this->translator->trans($message)]);
    }

    /**
     * Uma pasta, ou o que o sistema de quem zipou acrescenta (__MACOSX,
     * .DS_Store, Thumbs.db): nem conta como ignorado.
     *
     * @param string $entry
     *
     * @return bool
     */
    private static function isJunk(string $entry): bool
    {
        return str_ends_with($entry, '/')
            || str_starts_with($entry, '__MACOSX/')
            || str_starts_with(basename($entry), '.')
            || basename($entry) === 'Thumbs.db';
    }

    /**
     * Tudo que foi guardado, até o que se estragou depois.
     *
     * @return list<string>
     */
    private function files(): array
    {
        $files = is_dir($this->directory) ? scandir($this->directory) : [];

        return array_values(array_filter($files === false ? [] : $files, self::isName(...)));
    }

    /**
     * @param string $name
     *
     * @return bool
     */
    private static function isName(string $name): bool
    {
        return preg_match('/^[0-9a-f]{32}\.webp$/D', $name) === 1;
    }

    /**
     * Um WebP diz no começo quantos bytes tem: "RIFF" e o tamanho do resto.
     *
     * @param string $path
     *
     * @return bool
     *
     * @psalm-suppress TaintedFile, TaintedSSRF isName() já conferiu o nome: 32 letras e números, sem barra
     */
    private static function isWhole(string $path): bool
    {
        $start = is_file($path) ? (string) @file_get_contents($path, length: 8) : '';

        return strlen($start) === 8 && str_starts_with($start, 'RIFF') && self::number($start, 4) + 8 <= filesize($path);
    }

    /**
     * Os números de um WebP: 4 bytes, do menor para o maior.
     *
     * @param string $content
     * @param int    $at
     *
     * @return int
     */
    private static function number(string $content, int $at): int
    {
        /** @var array{1: int}|false $bytes */
        $bytes = unpack('V', $content, $at);

        return $bytes === false ? 0 : $bytes[1];
    }
}
