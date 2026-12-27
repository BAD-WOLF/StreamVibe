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
     * Um PNG com o fundo transparente e um quadrado da cor pedida no meio.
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
}
