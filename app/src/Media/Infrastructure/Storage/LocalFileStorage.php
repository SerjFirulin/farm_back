<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Storage;

use App\Media\Application\FileStorage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Files in a local directory served by nginx (public/uploads in dev).
 */
final readonly class LocalFileStorage implements FileStorage
{
    private const int FILE_MODE = 0644;

    public function __construct(
        private Filesystem $filesystem,
        #[Autowire(param: 'app.media_directory')]
        private string $directory,
        #[Autowire(param: 'app.media_base_url')]
        private string $baseUrl,
    ) {
    }

    public function store(string $sourceFile, string $path): void
    {
        $target = $this->absolute($path);
        $this->filesystem->copy($sourceFile, $target);
        // copy() keeps the 0600 mode of the PHP upload temp file; the web server must be able to read the image.
        $this->filesystem->chmod($target, self::FILE_MODE);
    }

    public function delete(string $path): void
    {
        $this->filesystem->remove($this->absolute($path));
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->exists($this->absolute($path));
    }

    public function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.$path;
    }

    private function absolute(string $path): string
    {
        if (str_contains($path, '..')) {
            throw new \InvalidArgumentException('Storage path must not contain "..".');
        }

        return rtrim($this->directory, '/').'/'.$path;
    }
}
