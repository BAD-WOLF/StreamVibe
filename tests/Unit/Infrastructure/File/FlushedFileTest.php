<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\File;

use App\Infrastructure\File\FlushedFile;
use PHPUnit\Framework\TestCase;

/**
 * NOTA (dez/2026): criado com a classe.
 */
final class FlushedFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/flushed-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testTheContentReplacesWhatWasThere(): void
    {
        $this->assertTrue(FlushedFile::write($this->path, 'a longer content'));
        $this->assertTrue(FlushedFile::write($this->path, 'new'));

        $this->assertSame('new', file_get_contents($this->path));
    }

    public function testAFileThatCannotBeWrittenIsTold(): void
    {
        $this->assertFalse(FlushedFile::write($this->path . '/no/such/folder', 'x'));
    }
}
