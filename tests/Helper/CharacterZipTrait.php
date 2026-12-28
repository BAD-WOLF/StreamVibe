<?php

declare(strict_types=1);

namespace App\Tests\Helper;

use ZipArchive;

/**
 * Zips de personagens para os testes.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
trait CharacterZipTrait
{
    /**
     * @param array<string, string> $files nome dentro do zip => conteúdo
     */
    private function makeZip(array $files, bool $compress = true): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'characters');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
            $zip->setCompressionName($name, $compress ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE);
        }

        $zip->close();

        return $path;
    }

    /**
     * Um zip com uma imagem boa e outra em que um bit trocou no caminho: ele
     * abre, mas a soma da segunda não bate.
     */
    private function makeDamagedZip(): string
    {
        $bad = $this->makePng(41, 41, 20);
        $path = $this->makeZip(['good.png' => $this->makePng(40, 40, 10), 'bad.png' => $bad], compress: false);
        $bytes = (string) file_get_contents($path);
        $position = strpos($bytes, $bad);
        $this->assertNotFalse($position);
        $bytes[$position + 60] = chr(ord($bytes[$position + 60]) ^ 1);
        file_put_contents($path, $bytes);

        return $path;
    }

    /**
     * Um PNG com o fundo transparente e um quadrado da cor pedida no meio.
     *
     * @param int<1, max> $width
     * @param int<1, max> $height
     * @param int<0, 255> $red
     */
    private function makePng(int $width, int $height, int $red = 255): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle(
            $image,
            intdiv($width, 4),
            intdiv($height, 4),
            intdiv($width * 3, 4),
            intdiv($height * 3, 4),
            (int) imagecolorallocate($image, $red, 0, 0),
        );
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * Um WebP animado com um quadro para cada PNG, todos do mesmo tamanho. O GD
     * não escreve um: os quadros saem dele, um a um, e são montados aqui.
     */
    private function makeAnimatedWebp(int $width, int $height, string ...$frames): string
    {
        $size = substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);
        $chunk = static fn (string $type, string $data): string => $type . pack('V', strlen($data)) . $data . str_repeat("\0", strlen($data) % 2);
        $body = $chunk('VP8X', "\x12\0\0\0" . $size) . $chunk('ANIM', "\0\0\0\0\0\0");

        foreach ($frames as $frame) {
            $image = imagecreatefromstring($frame);
            $this->assertNotFalse($image);
            imagesavealpha($image, true);
            ob_start();
            imagewebp($image, null, IMG_WEBP_LOSSLESS);
            // sem o começo do arquivo (RIFF, tamanho, WEBP), sobra o quadro
            $body .= $chunk('ANMF', str_repeat("\0", 6) . $size . "\x64\0\0\0" . substr((string) ob_get_clean(), 12));
        }

        return 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
    }
}
