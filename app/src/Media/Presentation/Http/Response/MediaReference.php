<?php

declare(strict_types=1);

namespace App\Media\Presentation\Http\Response;

use App\Media\Application\MediaUrls;
use App\Media\Domain\Model\MediaFile;

/**
 * An image attached to a record in administration views: {"id": 5, "url": "https://..."}.
 */
final readonly class MediaReference
{
    public function __construct(
        public int $id,
        public string $url,
    ) {
    }

    public static function of(?MediaFile $file, MediaUrls $media): ?self
    {
        return null === $file ? null : new self($file->id(), $media->url($file));
    }
}
