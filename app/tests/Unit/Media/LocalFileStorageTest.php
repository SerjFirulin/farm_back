<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media;

use App\Media\Infrastructure\Storage\LocalFileStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LocalFileStorageTest extends TestCase
{
    private Filesystem $filesystem;
    private string $directory;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->directory = sys_get_temp_dir().'/local-file-storage-'.bin2hex(random_bytes(6));
        $this->filesystem->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->directory);
    }

    public function testStoredFileIsReadableByWebServer(): void
    {
        // PHP upload temp files are created with mode 0600.
        $source = $this->directory.'/upload.tmp';
        file_put_contents($source, 'image');
        chmod($source, 0600);

        $storage = new LocalFileStorage($this->filesystem, $this->directory.'/uploads', 'http://localhost:8080/uploads');
        $storage->store($source, '2026/12/logo.png');

        $stored = $this->directory.'/uploads/2026/12/logo.png';
        clearstatcache(true, $stored);
        self::assertSame('image', file_get_contents($stored));
        self::assertSame(0644, fileperms($stored) & 0777);
        self::assertTrue($storage->exists('2026/12/logo.png'));

        $storage->delete('2026/12/logo.png');
        self::assertFalse($storage->exists('2026/12/logo.png'));
    }
}
