<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import;

use App\Media\Domain\Model\MediaFile;

/**
 * A checked logo file of a data directory (a game logo or the picture of a season card). An uploaded logo is taken for
 * the same picture when its type, size in bytes and dimensions match: the storage gives no access to the file content.
 */
final readonly class LogoSpec
{
    public function __construct(
        public string $path,
        public string $mimeType,
        public int $size,
        public int $width,
        public int $height,
    ) {
    }

    public function matches(MediaFile $file): bool
    {
        return $file->mimeType() === $this->mimeType
            && $file->size() === $this->size
            && $file->width() === $this->width
            && $file->height() === $this->height;
    }
}
