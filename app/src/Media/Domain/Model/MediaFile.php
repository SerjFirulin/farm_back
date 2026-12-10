<?php

declare(strict_types=1);

namespace App\Media\Domain\Model;

/**
 * An uploaded image. Games, servers and news reference it; it cannot be deleted while referenced.
 */
class MediaFile
{
    private ?int $id = null;

    public function __construct(
        private string $path,
        private string $mimeType,
        private int $size,
        private int $width,
        private int $height,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Media file is not persisted yet.');
        }

        return $this->id;
    }

    /**
     * Storage path relative to the storage root, e.g. "2026/11/3f9c...e1.png".
     */
    public function path(): string
    {
        return $this->path;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
