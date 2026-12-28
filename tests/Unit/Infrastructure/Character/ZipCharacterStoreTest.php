<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Character;

use App\Domain\Exception\UserValidationException;
use App\Infrastructure\Character\ZipCharacterStore;
use App\Tests\Helper\CharacterZipTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class ZipCharacterStoreTest extends TestCase
{
    use CharacterZipTrait;

    private string $root;

    private ZipCharacterStore $store;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/characters-' . bin2hex(random_bytes(6));
        $this->store = new ZipCharacterStore($this->root . '/images', new IdentityTranslator());
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testBeforeTheFirstUploadThereIsNothing(): void
    {
        $this->assertTrue($this->store->writable());
        $this->assertSame([], $this->store->names());
        $this->assertSame(0, $this->store->clear());
    }

    public function testEveryImageOfAnyFolderIsUnpacked(): void
    {
        $unpacked = $this->store->unpack($this->makeZip([
            'one.png' => $this->makePng(40, 40, 10),
            'a folder/ünï code (2).PNG' => $this->makePng(40, 40, 20),
            'a folder/again.png' => $this->makePng(40, 40, 10),
            'readme.txt' => 'not an image',
            'broken.png' => "\x89PNG\r\n\x1a\nnothing else",
            '__MACOSX/._one.png' => 'junk',
            'a folder/.DS_Store' => 'junk',
        ]));

        $this->assertSame([2, 1, 1, 1], [$unpacked->added, $unpacked->repeated, $unpacked->damaged, $unpacked->ignored]);
        $this->assertCount(2, $this->store->names());
    }

    public function testTheSameZipTwiceAddsNothing(): void
    {
        $zip = $this->makeZip(['one.png' => $this->makePng(40, 40)]);
        $this->store->unpack($zip);
        $unpacked = $this->store->unpack($zip);

        $this->assertSame([0, 1, 0], [$unpacked->added, $unpacked->repeated, $unpacked->ignored]);
        $this->assertCount(1, $this->store->names());
    }

    public function testAnImageIsShrunkAndKeepsItsTransparency(): void
    {
        $this->store->unpack($this->makeZip(['big.png' => $this->makePng(1440, 720)]));
        $path = $this->store->path($this->store->names()[0]);
        $this->assertNotNull($path);

        $image = imagecreatefromwebp($path);
        $this->assertNotFalse($image);
        $this->assertSame([720, 360], [imagesx($image), imagesy($image)]);
        $this->assertSame(127, imagecolorsforindex($image, (int) imagecolorat($image, 2, 2))['alpha']);
        $this->assertSame(0, imagecolorsforindex($image, (int) imagecolorat($image, 360, 180))['alpha']);
    }

    /**
     * O GD recusa um WebP animado, e ele era contado como estragado.
     */
    public function testTheFirstFrameOfAnAnimatedWebpIsKept(): void
    {
        $animated = $this->makeAnimatedWebp(80, 40, $this->makePng(80, 40, 200), $this->makePng(80, 40, 20));
        $this->assertFalse(@imagecreatefromstring($animated));

        $unpacked = $this->store->unpack($this->makeZip(['animated.webp' => $animated]));
        $this->assertSame([1, 0], [$unpacked->added, $unpacked->damaged]);

        $image = imagecreatefromwebp((string) $this->store->path($this->store->names()[0]));
        $this->assertNotFalse($image);
        $this->assertSame([80, 40], [imagesx($image), imagesy($image)]);
        $this->assertSame(127, imagecolorsforindex($image, (int) imagecolorat($image, 2, 2))['alpha']);
        $this->assertEqualsWithDelta(200, imagecolorsforindex($image, (int) imagecolorat($image, 40, 20))['red'], 8);
    }

    /**
     * Um bit trocado no caminho: o zip abre, mas a soma não bate.
     */
    public function testADamagedFileIsCountedAndNotSaved(): void
    {
        $good = $this->makePng(40, 40, 10);
        $bad = $this->makePng(41, 41, 20);
        $path = $this->makeZip(['good.png' => $good, 'bad.png' => $bad], compress: false);
        $bytes = (string) file_get_contents($path);
        $position = strpos($bytes, $bad);
        $this->assertNotFalse($position);
        $bytes[$position + 60] = chr(ord($bytes[$position + 60]) ^ 1);
        file_put_contents($path, $bytes);

        $unpacked = $this->store->unpack($path);

        $this->assertSame([1, 1], [$unpacked->added, $unpacked->damaged]);
        $this->assertCount(1, $this->store->names());
    }

    /**
     * NOTA (dez/2026): a máquina desligou logo depois do envio, e as imagens
     * voltaram vazias. Elas iam para as telas, e o navegador as guardava.
     */
    public function testAnImageLostWithTheMachineIsNotShownAndTheSameZipBringsItBack(): void
    {
        $zip = $this->makeZip(['1.png' => $this->makePng(40, 40, 10), '2.png' => $this->makePng(40, 40, 90), '3.png' => $this->makePng(40, 40, 200)]);
        $this->store->unpack($zip);
        [$empty, $cut, $good] = $this->store->names();
        $content = (string) file_get_contents($this->root . '/images/' . $cut);
        file_put_contents($this->root . '/images/' . $empty, '');
        file_put_contents($this->root . '/images/' . $cut, substr($content, 0, -10));

        $this->assertSame([$good], $this->store->names());
        $this->assertNull($this->store->path($empty));
        $this->assertNull($this->store->path($cut));

        $unpacked = $this->store->unpack($zip);
        $this->assertSame([2, 1], [$unpacked->added, $unpacked->repeated]);
        $this->assertSame([$empty, $cut, $good], $this->store->names());
        $this->assertSame($content, file_get_contents((string) $this->store->path($cut)));
    }

    public function testAZipCutInHalfIsRefused(): void
    {
        $path = $this->makeZip(['one.png' => $this->makePng(40, 40)]);
        file_put_contents($path, substr((string) file_get_contents($path), 0, -40));

        $this->expectException(UserValidationException::class);
        $this->store->unpack($path);
    }

    public function testNothingLeavesTheDirectory(): void
    {
        $this->store->unpack($this->makeZip(['../../escaped.png' => $this->makePng(40, 40)]));

        $this->assertSame(['images'], array_values(array_diff((array) scandir($this->root), ['.', '..'])));
        $this->assertNull($this->store->path('../images/' . $this->store->names()[0]));
        $this->assertNull($this->store->path(str_repeat('0', 32) . '.webp'));
    }

    public function testAFileThatIsNotAZipIsRefused(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'characters');
        file_put_contents($path, 'not a zip');

        $this->expectException(UserValidationException::class);
        $this->store->unpack($path);
    }

    public function testAZipWithoutImagesIsRefused(): void
    {
        $this->expectException(UserValidationException::class);
        $this->store->unpack($this->makeZip(['readme.txt' => 'not an image']));
    }

    public function testClearDeletesEveryImage(): void
    {
        $this->store->unpack($this->makeZip(['1.png' => $this->makePng(40, 40, 1), '2.png' => $this->makePng(40, 40, 99)]));
        // a que se estragou também sai
        file_put_contents($this->root . '/images/' . $this->store->names()[0], '');

        $this->assertSame(2, $this->store->clear());
        $this->assertSame(['.', '..'], scandir($this->root . '/images'));
    }
}
