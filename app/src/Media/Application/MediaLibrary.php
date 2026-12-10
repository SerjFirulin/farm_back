<?php

declare(strict_types=1);

namespace App\Media\Application;

use App\Media\Domain\MediaRepository;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use Psr\Clock\ClockInterface;

/**
 * Uploaded images. Files get unique generated names; the client file name is not used.
 * Replacing an image means uploading a new one and referencing it; the old one is deleted separately.
 */
final readonly class MediaLibrary implements MediaUrls
{
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private MediaRepository $files,
        private FileStorage $storage,
        private ClockInterface $clock,
    ) {
    }

    public function upload(UploadedImage $image): MediaFile
    {
        $extension = self::EXTENSIONS[$image->mimeType]
            ?? throw new DomainRuleViolation('unsupported_media_type', 'Only JPEG, PNG and WebP images are allowed.');

        $dimensions = getimagesize($image->temporaryFile);
        $size = filesize($image->temporaryFile);

        if (false === $dimensions || false === $size) {
            throw new DomainRuleViolation('invalid_image', 'File is not a readable image.');
        }

        $now = $this->clock->now();
        $path = \sprintf('%s/%s.%s', $now->format('Y/m'), bin2hex(random_bytes(16)), $extension);

        $this->storage->store($image->temporaryFile, $path);

        try {
            $file = new MediaFile($path, $image->mimeType, $size, $dimensions[0], $dimensions[1], $now);
            $this->files->save($file);
        } catch (\Throwable $exception) {
            $this->storage->delete($path);

            throw $exception;
        }

        return $file;
    }

    /**
     * @throws DomainConflict when the file is still used
     */
    public function delete(int $id): void
    {
        $file = $this->get($id);
        $path = $file->path();

        $this->files->remove($file);
        $this->storage->delete($path);
    }

    public function get(int $id): MediaFile
    {
        return $this->files->findById($id) ?? throw new NotFound('Media file', $id);
    }

    /**
     * Resolves an optional reference from a request: null stays null, an unknown id is an error.
     */
    public function find(?int $id): ?MediaFile
    {
        return null === $id ? null : $this->get($id);
    }

    public function url(MediaFile $file): string
    {
        return $this->storage->url($file->path());
    }

    /**
     * @return Page<MediaFile>
     */
    public function list(PageRequest $request): Page
    {
        return $this->files->paginate($request);
    }
}
