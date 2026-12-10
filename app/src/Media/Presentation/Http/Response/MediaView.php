<?php

declare(strict_types=1);

namespace App\Media\Presentation\Http\Response;

use App\Media\Domain\Model\MediaFile;

final readonly class MediaView
{
    public function __construct(
        public int $id,
        public string $url,
        public string $mimeType,
        public int $size,
        public int $width,
        public int $height,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function fromFile(MediaFile $file, string $url): self
    {
        return new self($file->id(), $url, $file->mimeType(), $file->size(), $file->width(), $file->height(), $file->createdAt());
    }
}
